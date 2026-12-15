#!/usr/bin/env python3
"""Mitlesen im Team-Chat: Auslöser, Filter, nur lesend, stille Erwähnung, Antwort ohne Ping, Grenzen, Abschalten."""
import sys, os, re, json, subprocess, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
import requests
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', '--default-character-set=utf8mb4', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits; delete from vt_locks; delete from vt_ai_jobs')
subprocess.run('pkill -f fake_servers.py; pkill -f fake_ai_tools.py; pkill -f fake_cc.py', shell=True); time.sleep(0.5)
srv = subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), 'fake_ai_tools.py')]); time.sleep(1.0)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)
try:
    a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
    code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']; ME = me['id']
    a.api('PATCH', '/admin/settings', {'ai': {'enabled': True, 'endpoint': 'http://127.0.0.1:2199/v1', 'model': 'test-modell', 'key': 'k'}, 'assistant': {'enabled': True, 'mode': 'direct', 'listen': True}}, expect=200)
    BOT = [u for u in a.api('GET', '/users')[1] if u['is_assistant']][0]['id']
    code, ws = a.api('POST', '/workspaces', {'name': f'Mitlesen-WS-{int(time.time())}'}, expect=200); WID = ws['id']
    code, pr = a.api('POST', f'/workspaces/{WID}/projects', {'name': 'Mitlesen-Projekt'}, expect=200); PID = pr['id']
    code, task = a.api('POST', f'/projects/{PID}/tasks', {'title': 'Originaltitel'}, expect=200); TID = task['id']
    BOB = f'lis{int(time.time())}@example.test'
    a.api('POST', '/invitations', {'email': BOB, 'workspace_id': WID}, expect=200)
    inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
    bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
    bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob Mitleser'}, allow_redirects=False)
    code, bme = bob.api('GET', '/me', expect=200); bob.csrf = bme['csrf']; BID = bme['id']
    chans = a.api('GET', '/chat/channels', expect=200)[1]
    WCH = [c for c in chans if c['type'] == 'workspace' and c.get('workspace_id') == WID][0]['id']
    secret = a.api('GET', '/admin/settings')[1]['cron']['secret']

    def say(client, text, ch=WCH, parent=None):
        body = {'body': text}
        if parent: body['parent_id'] = parent
        code, m = client.api('POST', f'/chat/channels/{ch}/messages', body, expect=200); return m
    def jobs(kind=None, status=None):
        q = 'select count(*) from vt_ai_jobs where 1=1' + (f" and kind='{kind}'" if kind else '') + (f" and status='{status}'" if status else '')
        return int(sql(q))
    def run_cron():
        sql("update vt_ai_jobs set created_at=date_sub(now(), interval 2 minute) where status='pending'"); sql('delete from vt_locks')
        return requests.get(f'{BASE}/cron/assistant?key={secret}&force=1').json()
    def msgs(ch=WCH): return a.api('GET', f'/chat/channels/{ch}/messages?limit=80', expect=200)[1]['messages']
    def bot_after(mid, ch=WCH):
        out = sql(f"select id, ifnull(parent_id,0), replace(replace(body,char(10),' '),char(9),' ') from vt_messages where channel_id={ch} and user_id={BOT} and id>{mid} and deleted_at is null order by id")
        rows = []
        for l in out.splitlines():
            i, pid, body = l.split('\t', 2); rows.append({'id': int(i), 'parent_id': int(pid) or None, 'body': body})
        return rows

    # --- Einstellung
    st = a.api('GET', '/admin/settings', expect=200)[1]['assistant']; ok(st['listen'] is True, 'Mitlesen ist standardmässig an')

    # --- 1. Frage ans Team: Der Assistent meldet sich als Thread, mit stiller Erwähnung (kein Ping)
    notif0 = int(sql(f"select count(*) from vt_notifications where user_id={ME} and type='mention'"))
    m1 = say(a, f'Wer hat nächste Woche Zeit für die Kursplanung? WERHATZEIT ws={WID}')
    ok('ai_job' not in m1, 'Mitlesen löst im Browser keinen Auftrag aus')
    ok(jobs('listen', 'pending') == 1 and jobs('ask') == 0, 'Ein Mitlese-Auftrag wartet')
    res = run_cron(); ok(res['result']['jobs'] >= 1, 'Cron arbeitet den Mitlese-Auftrag ab')
    rep = bot_after(m1['id']); ok(len(rep) == 1, 'Der Assistent antwortet genau einmal')
    ok(rep[0]['parent_id'] == m1['id'], 'Die Antwort steht als Thread unter der Nachricht (Kanal bleibt ruhig)')
    ok(rep[0]['body'].startswith(f'@[{ME}|') and 'Soll ich' in rep[0]['body'], 'Die Antwort nennt die Person und bietet an, statt zu handeln')
    ok(int(sql(f"select count(*) from vt_notifications where user_id={ME} and type='mention'")) == notif0, 'Keine Benachrichtigung (kein Ping) für die stille Erwähnung')

    # --- 2. Antwort ohne Erwähnung wird als Antwort auf seine Frage verstanden und ausgeführt
    before = len(a.api('GET', f'/projects/{PID}/tasks', expect=200)[1])
    m2 = say(a, f'Ja bitte, mach das. ANLEGEN project={PID}', parent=m1['id'])
    ok('ai_job' in m2, 'Antwort im Thread ohne @ löst einen Auftrag aus')
    code, run = a.api('POST', f'/assistant/jobs/{m2["ai_job"]}/run', {}, expect=200)
    ok(run['status'] == 'done' and len(a.api('GET', f'/projects/{PID}/tasks', expect=200)[1]) == before + 1, 'Nach der Zusage führt der Assistent aus und legt die Aufgabe an')
    ok(sql(f"select kind from vt_ai_jobs where id={m2['ai_job']}") == 'ask', 'Die Fortsetzung ist ein normaler Auftrag (Werkzeuge erlaubt)')

    # --- 3. Andere antworten im Thread: kein Auslöser
    j0 = jobs('ask')
    m3 = say(bob, 'Ich glaube, Marie hat nächste Woche keine Zeit wegen Ferien', parent=m1['id'])
    ok(jobs('ask') == j0 and 'ai_job' not in m3, 'Eine andere Person im Thread löst keinen Auftrag mit Werkzeugen aus')
    # --- 4. Gespräch ist weitergezogen / Frist abgelaufen
    # neue Frage, Assistent antwortet, dann schreibt Bob dazwischen, dann die Person: kein Auslöser mehr
    m4 = say(a, f'Wer hat denn kurzfristig Kapazität für eine Kundenanfrage? WERHATZEIT ws={WID}'); run_cron()
    r4 = bot_after(m4['id'])[0]
    say(bob, 'Ich würde das übernehmen, wenn es nicht zu viel ist', parent=m4['id'])
    m4b = say(a, 'Super, danke dir, dann machen wir es so wie besprochen', parent=m4['id'])
    ok('ai_job' not in m4b, 'Haben andere dazwischen geschrieben, endet die Fortsetzung')
    sql('delete from vt_ai_jobs')
    m5 = say(a, f'Wer hat Zeit für den Messeauftritt im Januar? WERHATZEIT ws={WID}'); run_cron(); r5 = bot_after(m5['id'])[0]
    sql(f"update vt_messages set created_at=date_sub(now(), interval 20 minute) where id={r5['id']}")
    m5b = say(a, 'Ja bitte leg das an, wie vorgeschlagen', parent=m5['id'])
    ok('ai_job' not in m5b, 'Nach 15 Minuten gilt die Antwort nicht mehr als Fortsetzung')

    # --- 5. Filter: nichts bei Smalltalk-Länge, Erwähnungen anderer, ohne Inhalt
    sql('delete from vt_ai_jobs')
    say(a, 'ok danke'); say(a, f'@[{BID}|Bob] kannst du das bitte bis Freitag noch erledigen und kurz Bescheid geben'); say(a, 'https://example.test/a/very/long/link/without/text')
    ok(jobs() == 0, 'Kurze Nachrichten, Nachrichten an eine Person und reine Links lösen nichts aus')

    # --- 6. Keine Antwort bei Smalltalk (Modell antwortet KEINE_ANTWORT)
    m6 = say(a, 'Danke euch allen, das war wirklich ein guter Tag heute'); run_cron()
    ok(not bot_after(m6['id']), 'Bei Smalltalk bleibt der Assistent still')
    ok(sql(f"select error from vt_ai_jobs where message_id={m6['id']}") == 'keine Antwort' and sql(f"select status from vt_ai_jobs where message_id={m6['id']}") == 'done', 'Der Auftrag ist als «keine Antwort» abgeschlossen')

    # --- 7. Nur lesend: Schreibversuch scheitert, Werkzeugliste enthält nur Lese-Werkzeuge
    sql('delete from vt_rate_limits; delete from vt_ai_jobs'); open('/tmp/vt-fake/ai-tools.log', 'w').close()
    m7 = say(a, f'Wir sollten den Titel der Aufgabe wirklich ändern, ich teste das. SCHREIBVERSUCH task={TID}'); run_cron()
    ok(jobs('listen', 'done') == 1, 'Der Mitlese-Auftrag lief'); ok(a.api('GET', f'/tasks/{TID}', expect=200)[1]['title'] == 'Originaltitel', 'Beim Mitlesen wird nichts verändert')
    log = [json.loads(l) for l in open('/tmp/vt-fake/ai-tools.log') if l.strip()]
    tools = {t['function']['name'] for t in (log[0]['body'].get('tools') or [])}
    ok(tools and tools <= {'get_context', 'find_users', 'search_tasks', 'list_tasks', 'get_task', 'list_projects', 'get_project', 'project_summary', 'workload', 'suggest_distribution', 'list_absences'}, 'Dem Modell werden nur Lese-Werkzeuge angeboten: ' + ', '.join(sorted(tools)))
    sysmsg = log[0]['body']['messages'][0]['content']
    ok('MITLESEN (WICHTIG' in sysmsg and 'KEINE_ANTWORT' in sysmsg, 'Der Prompt enthält die Mitlese-Regeln')
    ok('GEDÄCHTNIS (Notizen' not in sysmsg and 'AKTUELLE LAGE' not in sysmsg, 'Persönliches (Gedächtnis, Lage der Person) bleibt beim Mitlesen aussen vor')
    ok('NEUESTE NACHRICHT (nicht an dich gerichtet)' in json.dumps(log[0]['body']['messages']), 'Die Nachricht ist als nicht an den Assistenten gerichtet gekennzeichnet')

    # --- 8. Bündelung: nur die neueste Nachricht eines Kanals zählt
    sql('delete from vt_ai_jobs')
    say(a, 'Wir müssen noch klären, wer den Kundentermin am Dienstag übernimmt'); say(a, 'Also ich wäre am Dienstag eher nicht verfügbar wegen eines Termins')
    ok(jobs('listen', 'pending') == 1, 'Mehrere Nachrichten hintereinander ergeben nur einen wartenden Auftrag')

    # --- 9. Fehler bleiben still
    sql('delete from vt_ai_jobs; delete from vt_rate_limits')
    a.api('PATCH', '/admin/settings', {'ai': {'endpoint': 'http://127.0.0.1:1/v1'}}, expect=200)
    m9 = say(a, 'Hat jemand eine Idee, wie wir den Prozess verbessern könnten? LAUT'); run_cron()
    ok(sql(f"select status from vt_ai_jobs where message_id={m9['id']}") == 'failed' and not bot_after(m9['id']), 'Fehler beim Mitlesen erzeugen keine Meldung im Kanal')
    a.api('PATCH', '/admin/settings', {'ai': {'endpoint': 'http://127.0.0.1:2199/v1'}}, expect=200)

    # --- 10. Grenzen pro Kanal
    sql('delete from vt_ai_jobs; delete from vt_rate_limits')
    for i in range(12): say(a, f'Ich habe hier eine längere Frage Nummer {i} an das ganze Team gerade')
    ok(jobs('listen') <= 1, 'Pro Kanal wartet höchstens ein Mitlese-Auftrag')
    sql('delete from vt_ai_jobs; delete from vt_rate_limits')
    cnt = 0
    for i in range(12):
        say(a, f'Ich habe hier eine längere Frage Nummer {i} an das ganze Team gerade'); cnt += jobs('listen', 'pending'); sql("update vt_ai_jobs set status='done'")
    ok(cnt == 8, f'Rate-Limit je Kanal greift: {cnt} von 12 Nachrichten')

    # --- 11. Persönlicher Chat und Abschalten
    sql('delete from vt_ai_jobs; delete from vt_rate_limits')
    a.api('PATCH', '/admin/settings', {'assistant': {'listen': False}}, expect=200)
    say(a, 'Das ist eine längere Nachricht für das Team, die normalerweise etwas auslösen würde'); ok(jobs() == 0, 'Abgeschaltet: kein Mitlesen')
    DM = a.api('GET', '/assistant/channel', expect=200)[1]['id']
    code, md = a.api('POST', f'/chat/channels/{DM}/messages', {'body': 'Hallo Assistent, bitte kurz'}, expect=200)
    ok('ai_job' in md, 'Der private Chat funktioniert unabhängig vom Mitlesen')
    a.api('PATCH', '/admin/settings', {'assistant': {'listen': True}}, expect=200)
    a.api('PATCH', '/admin/settings', {'assistant': {'enabled': False}}, expect=200)
    sql('delete from vt_ai_jobs'); say(a, 'Eine weitere längere Nachricht an das gesamte Team, ohne Assistenten'); ok(jobs() == 0, 'Ohne aktivierten Assistenten wird nichts gelesen')
    a.api('PATCH', '/admin/settings', {'assistant': {'enabled': True}}, expect=200)
    ok(bob.api('PATCH', '/admin/settings', {'assistant': {'listen': False}})[0] in (401, 403), 'Nur Administratoren ändern die Einstellung')
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
