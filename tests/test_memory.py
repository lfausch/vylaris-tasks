#!/usr/bin/env python3
"""Gedächtnis und Erinnerungen des Assistenten: API, Rechte, Prompt, Werkzeuge mit Rückgängig, Cron-Auslösung, wiederkehrende Aufträge, Lage im Kontext."""
import sys, os, re, json, subprocess, time
from datetime import datetime, timedelta
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
def esc(t): return json.dumps(t)[1:-1]
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', '--default-character-set=utf8mb4', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits; delete from vt_locks')
subprocess.run('pkill -f fake_servers.py; pkill -f fake_ai_tools.py; pkill -f fake_cc.py', shell=True); time.sleep(0.5)
srv = subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), 'fake_ai_tools.py')]); time.sleep(1.0)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)
try:
    a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
    code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']; AID = me['id']
    a.api('PATCH', '/admin/settings', {'ai': {'enabled': True, 'endpoint': 'http://127.0.0.1:2199/v1', 'model': 'test-modell', 'key': 'k'}, 'assistant': {'enabled': True}}, expect=200)
    sql(f'delete from vt_assistant_memories; delete from vt_assistant_reminders')
    code, ws = a.api('POST', '/workspaces', {'name': 'Zeit-Gedächtnis-WS'}, expect=200); wid = ws['id']
    BOB = f'mem{int(time.time())}@example.test'
    a.api('POST', '/invitations', {'email': BOB, 'workspace_id': wid}, expect=200)
    inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
    bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
    bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob Gedächtnis'}, allow_redirects=False)
    code, bme = bob.api('GET', '/me', expect=200); bob.csrf = bme['csrf']; BID = bme['id']
    ch = a.api('GET', '/assistant/channel', expect=200)[1]
    bot = [u for u in a.api('GET', '/users')[1] if u['is_assistant']][0]['id']

    # ---- Gedächtnis per API
    code, m1 = a.api('POST', '/assistant/memories', {'body': 'Ich bevorzuge kurze Antworten'}, expect=200)
    ok(a.api('POST', '/assistant/memories', {'body': 'Ich bevorzuge kurze Antworten'})[1].get('duplicate') is True, 'Doppelte Notiz wird nicht erneut gespeichert')
    ok(a.api('POST', '/assistant/memories', {'body': '   '})[0] == 422, 'Leere Notiz abgelehnt')
    ok(len(bob.api('GET', '/assistant/memories', expect=200)[1]) == 0, 'Gedächtnis ist privat')
    ok(bob.api('DELETE', f'/assistant/memories/{m1["id"]}')[0] == 404, 'Fremde Notiz lässt sich nicht löschen')

    # ---- Werkzeug «remember» mit Rückgängig, und Notiz erscheint im Prompt
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'MERKEN'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    ok(sql(f"select count(*) from vt_assistant_memories where user_id={AID} and body like 'Max übernimmt%'") == '1', 'Assistent merkt sich etwas auf Zuruf')
    code, r = a.api('GET', f'/chat/channels/{ch["id"]}/messages?limit=10', expect=200)
    act = [x for x in r['messages'] if x['user_id'] == bot][-1]['ai_actions'][0]
    ok(act['tool'] == 'remember' and act['undoable'], 'Notiz steht im Aktionsprotokoll mit Rückgängig')
    a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    ok(sql(f"select count(*) from vt_assistant_memories where user_id={AID} and body like 'Max übernimmt%'") == '0', 'Rückgängig entfernt die Notiz')
    a.api('POST', '/assistant/memories', {'body': 'Max übernimmt alle Kundenanfragen'}, expect=200)
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'KOMMENTAR task=0'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    log = open('/tmp/vt-fake/ai-tools.log').read()
    ok(esc('GEDÄCHTNIS') in log and esc('Max übernimmt alle Kundenanfragen') in log and 'kurze Antworten' in log, 'Gedächtnis steht im Prompt')
    ok('AKTUELLE LAGE' in log and 'Eigene offene Aufgaben' in log, 'Aktuelle Lage steht im Prompt')
    mid = sql(f"select id from vt_assistant_memories where user_id={AID} and body like 'Max%'")
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': f'VERGESSEN mem={mid}'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    ok(sql(f'select count(*) from vt_assistant_memories where id={mid}') == '0', 'Assistent vergisst auf Zuruf')

    # ---- Erinnerungen per API
    soon = (datetime.now() + timedelta(minutes=30)).strftime('%Y-%m-%d %H:%M')
    ok(a.api('POST', '/assistant/reminders', {'remind_at': '2020-01-01 10:00', 'text': 'alt'})[0] == 422, 'Zeitpunkt in der Vergangenheit abgelehnt')
    ok(a.api('POST', '/assistant/reminders', {'remind_at': soon, 'text': ''})[0] == 422, 'Erinnerung ohne Text abgelehnt')
    code, r1 = a.api('POST', '/assistant/reminders', {'remind_at': soon, 'text': 'Nur Hinweis'}, expect=200)
    ok(len(a.api('GET', '/assistant/reminders', expect=200)[1]) >= 1 and bob.api('GET', '/assistant/reminders', expect=200)[1] == [], 'Erinnerungen sind privat')
    ok(bob.api('DELETE', f'/assistant/reminders/{r1["id"]}')[0] == 404, 'Fremde Erinnerung lässt sich nicht löschen')

    # ---- Cron: fällig machen und auslösen
    sql(f"update vt_assistant_reminders set remind_at=date_sub(now(), interval 1 minute) where id={r1['id']}")
    sql('delete from vt_locks'); secret = a.api('GET', '/admin/settings')[1]['cron']['secret']
    r = requests.get(f'{BASE}/cron/wakeups?key={secret}'); ok(r.status_code == 200 and r.json()['result'].get('delivered') == 1, 'Cron liefert die fällige Erinnerung aus')
    code, msgs = a.api('GET', f'/chat/channels/{ch["id"]}/messages?limit=5', expect=200)
    ok(any('Erinnerung: Nur Hinweis' in x['body'] for x in msgs['messages'] if x['user_id'] == bot), 'Erinnerung erscheint im privaten Chat')
    ok(sql(f"select done_at is not null from vt_assistant_reminders where id={r1['id']}") == '1', 'Einmalige Erinnerung gilt als erledigt')
    sql('delete from vt_locks'); r = requests.get(f'{BASE}/cron/wakeups?key={secret}'); ok(r.json()['result'].get('delivered') == 0, 'Nicht doppelt ausgeliefert')

    # ---- Werkzeug «create_reminder» mit Auftrag und Wiederholung
    sql('delete from vt_rate_limits')
    when = (datetime.now() + timedelta(hours=2)).strftime('%Y-%m-%d %H:%M')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': f'ERINNERN {when}'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    row = sql(f"select id,repeat_every,instruction is not null from vt_assistant_reminders where user_id={AID} and text='Angebot prüfen' order by id desc limit 1").split('\t')
    ok(len(row) == 3 and row[1] == 'daily' and row[2] == '1', 'Assistent legt Erinnerung mit Auftrag und Wiederholung an')
    rid = row[0]
    sql(f"update vt_assistant_reminders set remind_at=date_sub(now(), interval 1 minute) where id={rid}")
    sql('delete from vt_locks'); r = requests.get(f'{BASE}/cron/wakeups?key={secret}')
    ok(r.json()['result'].get('jobs') == 1, 'Fälliger Auftrag startet einen Assistenten-Job')
    ok(sql(f"select done_at is null and remind_at > now() from vt_assistant_reminders where id={rid}") == '1', 'Wiederholung wird auf den nächsten Zeitpunkt gesetzt')
    jid = sql(f'select id from vt_ai_jobs where user_id={AID} order by id desc limit 1')
    ok(sql(f"select count(*) from vt_messages where id=(select message_id from vt_ai_jobs where id={jid}) and body like '%Fasse offene Aufgaben zusammen%'") == '1', 'Der Auftrag steht transparent im Chat')
    a.api('POST', f'/assistant/jobs/{jid}/run', {}, expect=200)
    ok(sql(f'select status from vt_ai_jobs where id={jid}') == 'done', 'Der Job läuft durch')
    act = [x for x in a.api('GET', f'/assistant/actions?limit=20', expect=200)[1] if x['tool'] == 'create_reminder']
    ok(act and act[0]['undoable'], 'Erinnerung hat Rückgängig')

    # ---- Personenübersicht und Namenssuche
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': f'PERSON user={BID}'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    log = open('/tmp/vt-fake/ai-tools.log').read()
    ok(esc('Bob Gedächtnis') in log and 'offen' in log, 'find_users und person_overview liefern Daten')
    # ---- Nachfrage-Schleife: Zustimmung ohne Werkzeugaufruf wird einmal angestossen
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'Ja NUDGE'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    code, msgs = a.api('GET', f'/chat/channels/{ch["id"]}/messages?limit=3', expect=200)
    last = [x for x in msgs['messages'] if x['user_id'] == bot][-1]['body']
    ok(last == 'Erledigt.', 'Zustimmung ohne Werkzeugaufruf löst genau einen Anstoss aus und der Assistent handelt')
    ok(int(sql("select steps from vt_ai_jobs order by id desc limit 1")) == 3, 'Anstoss erfolgt nur einmal')
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'NUDGE'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    code, msgs = a.api('GET', f'/chat/channels/{ch["id"]}/messages?limit=3', expect=200)
    ok('Soll ich das tun' in [x for x in msgs['messages'] if x['user_id'] == bot][-1]['body'] and int(sql("select steps from vt_ai_jobs order by id desc limit 1")) == 1, 'Ohne Zustimmung wird nicht angestossen')
    # ---- plan_work: Projekt, Aufgaben und Unteraufgaben in einem Schritt
    sql('delete from vt_rate_limits')
    code, ws2 = a.api('POST', '/workspaces', {'name': 'Zeit-Plan-WS'}, expect=200); w2 = ws2['id']
    fremd = int(sql("select id from vt_users where is_assistant=0 and id not in (select user_id from vt_workspace_members where workspace_id=%d) order by id desc limit 1" % w2))
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': f'PLANWERK ws={w2} user={AID} fremd={fremd}'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    pid = sql(f"select id from vt_projects where workspace_id={w2} and name='Zeit-Kurse'")
    ok(pid != '' and sql(f"select count(*) from vt_projects where workspace_id={w2} and name='Zeit-Kurse'") == '1', 'plan_work legt das Projekt an')
    ok(sql(f"select count(*) from vt_tasks where project_id={pid} and parent_id is null") == '3', 'plan_work legt alle drei Aufgaben an')
    ok(sql(f"select count(*) from vt_tasks where project_id={pid} and parent_id is not null") == '3', 'plan_work legt die Unteraufgaben an')
    ok(sql(f"select concat(priority,'/',estimate_minutes,'/',assignee_id) from vt_tasks where project_id={pid} and title like 'Kursinhalt%'") == f'3/480/{AID}', 'Priorität, Aufwand und Zuständige/r werden übernommen')
    ok(sql(f"select assignee_id is null from vt_tasks where project_id={pid} and title='Kurse vermarkten'") == '1', 'Nicht zuweisbare Person blockiert nicht: Aufgabe entsteht ohne Zuständige/n')
    ok(sql(f"select count(*) from vt_ai_actions where tool='plan_work' and status='done' and result like '%probleme%'") != '0', 'Probleme stehen im Ergebnis für den Bericht')
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': f'PLANWERK ws={w2} user={AID} fremd={fremd}'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    ok(sql(f"select count(*) from vt_projects where workspace_id={w2} and name='Zeit-Kurse'") == '1', 'Gleichnamiges Projekt wird wiederverwendet statt doppelt angelegt')
    code, r = a.api('GET', f'/chat/channels/{ch["id"]}/messages?limit=10', expect=200)
    act = [x for x in r['messages'] if x['user_id'] == bot][-1]['ai_actions'][0]
    a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    ok(sql(f"select count(*) from vt_tasks where project_id={pid} and archived=0") == '6', 'Rückgängig archiviert die Aufgaben der zweiten Ausführung')

    # ---- System-Prompt: Struktur und Inhalt
    sql('delete from vt_rate_limits')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'KOMMENTAR task=0'}, expect=200)
    a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    import json as _j
    sysmsg = ''
    for l in open('/tmp/vt-fake/ai-tools.log'):
        try: d = _j.loads(l)
        except Exception: continue
        ms = (d.get('body', d) or {}).get('messages') if isinstance(d, dict) else None
        if ms and ms[0]['role'] == 'system': sysmsg = ms[0]['content']
    for must in ['ARBEITSWEISE', 'plan_work', 'find_users', 'Benutzer-ID 12', 'HEUTE:', 'KONTEXT (vertrauenswürdig', 'GRENZEN UND SICHERHEIT', 'DATEN', 'GEDÄCHTNIS UND ERINNERUNGEN', 'ohne Zuständige']:
        ok(must in sysmsg, f'Prompt enthält «{must}»')
    for mustnot in ['Frage nur nach, wenn', 'Frage nur bei echten Lücken']:
        ok(mustnot not in sysmsg, f'Prompt enthält den widersprüchlichen Satz «{mustnot}» nicht mehr')
    ok(len(sysmsg.split('\nHEUTE:')[0]) < 7500, 'Prompt-Regeln bleiben unter 7500 Zeichen')

    # ---- Chat mit dem Assistenten löschen
    ok(bob.api('DELETE', '/assistant/channel/messages')[0] in (200, 403), 'Löschen betrifft nur den eigenen Chat')
    bch = bob.api('GET', '/assistant/channel', expect=200)[1]['id']
    sql(f"insert into vt_messages (channel_id,user_id,body) values ({bch},{BID},'Bobs Nachricht')")
    cnt = int(sql(f'select count(*) from vt_messages where channel_id={ch["id"]}')); ok(cnt > 0, 'Chat hat Nachrichten')
    sql("update vt_ai_jobs set status='done' where status in ('pending','running')")
    code, pm = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'laufender Auftrag'}, expect=200)
    ok(a.api('DELETE', '/assistant/channel/messages')[0] == 409, 'Löschen ist während eines laufenden Auftrags gesperrt')
    sql("update vt_ai_jobs set status='done' where status in ('pending','running')"); cnt = int(sql(f'select count(*) from vt_messages where channel_id={ch["id"]}'))
    code, r = a.api('DELETE', '/assistant/channel/messages', expect=200)
    ok(r['deleted'] == cnt and sql(f'select count(*) from vt_messages where channel_id={ch["id"]}') == '0', 'Chatverlauf wird gelöscht')
    ok(sql(f'select count(*) from vt_ai_actions where channel_id={ch["id"]}') == '0', 'Aktionsprotokoll wird gelöscht')
    ok(sql(f"select count(*) from vt_messages where channel_id={bch} and body='Bobs Nachricht'") == '1', 'Chat anderer Personen bleibt unberührt')
    ok(sql(f'select count(*) from vt_assistant_memories where user_id={AID}') != '0', 'Gedächtnis bleibt')
    ok(sql("select count(*) from vt_audit_log where action='assistant.chat_cleared'") != '0', 'Löschen wird protokolliert')
    code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': 'Hallo nochmal'}, expect=200)
    ok(m['id'], 'Neuer Chat funktioniert nach dem Löschen')
    sql("update vt_ai_jobs set status='done' where status in ('pending','running')")
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
