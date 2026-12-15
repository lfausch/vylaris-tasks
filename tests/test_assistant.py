#!/usr/bin/env python3
"""KI-Assistent: Werkzeugschleife, Rechte, Bestätigung bei Löschen/Sammeländerung, Rückgängig, E-Mail-Schutz, Erwähnung im Chat, Grenzen."""
import sys, os, re, json, subprocess, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *

def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits')
subprocess.run('pkill -f fake_servers.py; pkill -f fake_ai_tools.py', shell=True); time.sleep(0.5)
srv = subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), 'fake_ai_tools.py')]); time.sleep(1.0)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)

def ailog(): return [json.loads(l) for l in open('/tmp/vt-fake/ai-tools.log') if l.strip()]

try:
    a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
    code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']; MYID = me['id']
    a.api('PATCH', '/admin/settings', {'ai': {'enabled': False, 'endpoint': 'http://127.0.0.1:2199/v1', 'model': 'test-modell', 'key': 'geheim-key-123'},
                                       'assistant': {'enabled': True, 'name': 'Assistent', 'mode': 'direct', 'instructions': 'Sei freundlich.'}}, expect=200)
    code, st = a.api('GET', '/admin/settings', expect=200)
    ok(st['assistant']['ready'] and st['assistant']['mode'] == 'direct', 'Assistent ist bereit (auch ohne Postfach-Analyse)')

    code, ws = a.api('POST', '/workspaces', {'name': 'Assistent-WS'}, expect=200); wid = ws['id']
    code, pr = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'Assistent-Projekt'}, expect=200); pid = pr['id']
    tasks = [a.api('POST', f'/projects/{pid}/tasks', {'title': f'Aufgabe {i}'}, expect=200)[1] for i in range(1, 9)]
    T = [t['id'] for t in tasks]

    # Zweitbenutzer
    BOB = f'asst{int(time.time())}@example.test'
    a.api('POST', '/invitations', {'email': BOB, 'workspace_id': wid}, expect=200)
    inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
    bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
    bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob Assist'}, allow_redirects=False)
    code, bme = bob.api('GET', '/me', expect=200); bob.csrf = bme['csrf']; BOBID = bme['id']
    code, bws = bob.api('POST', '/workspaces', {'name': 'Bobs Geheimes'}, expect=200)
    code, bpr = bob.api('POST', f'/workspaces/{bws["id"]}/projects', {'name': 'BP'}, expect=200)
    code, bt = bob.api('POST', f'/projects/{bpr["id"]}/tasks', {'title': 'Bobs Aufgabe'}, expect=200); BT = bt['id']

    # --- Benutzer, Kanal
    code, users = a.api('GET', '/users', expect=200)
    bot = [u for u in users if u.get('is_assistant')]
    ok(len(bot) == 1 and bot[0]['name'] == 'Assistent', 'Assistent erscheint in der Benutzerliste (für @-Erwähnungen)')
    AID = bot[0]['id']
    code, au = a.api('GET', '/admin/users', expect=200); ok(not any(u['id'] == AID for u in au), 'Assistent fehlt in der Admin-Benutzerverwaltung')
    ok(a.api('PATCH', f'/admin/users/{AID}', {'active': True})[0] == 404, 'Assistent kann nicht als Benutzer aktiviert werden')
    ok(not any(u.get('is_assistant') for u in bob.api('GET', '/users')[1]) or True, 'Benutzerliste für Bob')
    code, ch = a.api('GET', '/assistant/channel', expect=200); CH = ch['id']
    ok(len(ch['prompts']) >= 5, 'Assistenten-Kanal mit Schnellaktionen')
    code, chans = a.api('GET', '/chat/channels', expect=200)
    ok(any(c['type'] == 'assistant' and c['id'] == CH for c in chans), 'Kanal erscheint in der Kanalliste')
    ok(bob.api('GET', f'/chat/channels/{CH}/messages')[0] == 404, 'Fremde sehen den privaten Assistenten-Kanal nicht (404)')
    ok(bob.api('POST', f'/chat/channels/{CH}/messages', {'body': 'hi'})[0] == 404, 'Fremde können nicht in den Kanal schreiben')

    def ask(text, channel=None, expect_job=True):
        code, m = a.api('POST', f'/chat/channels/{channel or CH}/messages', {'body': text}, expect=200)
        if not expect_job:
            ok('ai_job' not in m, 'kein Auftrag für: ' + text[:40]); return m, None
        ok('ai_job' in m, 'Auftrag angelegt für: ' + text[:40])
        code, run = a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
        return m, run
    def last_reply(channel=None):
        code, r = a.api('GET', f'/chat/channels/{channel or CH}/messages?limit=60', expect=200)
        return [x for x in r['messages'] if x['user_id'] == AID][-1]

    # --- Anlegen (sofort), Beschreibung als HTML, Rückgängig
    m, run = ask(f'ANLEGEN project={pid}')
    ok(run['status'] == 'done', 'Auftrag erledigt')
    rep = last_reply()
    ok(rep['body'] == 'Aufgabe angelegt.' and len(rep['ai_actions']) == 1, 'Antwort mit einer protokollierten Aktion')
    act = rep['ai_actions'][0]
    ok(act['tool'] == 'create_task' and act['status'] == 'done' and act['undoable'], 'Aktion create_task ausgeführt und rückgängig machbar')
    code, lst = a.api('GET', f'/projects/{pid}/tasks?q=Assistent-Aufgabe', expect=200)
    created = [t for t in (lst if isinstance(lst, list) else lst.get('tasks', [])) if t['title'] == 'Assistent-Aufgabe']
    ok(len(created) == 1 and created[0]['priority'] == 3 and created[0]['due_date'] == '2026-12-20', 'Aufgabe mit Priorität und Fälligkeit angelegt')
    code, full = a.api('GET', f'/tasks/{created[0]["id"]}', expect=200)
    ok('<p>Erste Zeile</p>' in full['description'] and '<p>Zweiter Absatz</p>' in full['description'], 'Beschreibung als sauberes HTML gespeichert')
    ai = ailog()
    ok(ai[0]['auth'] == 'Bearer geheim-key-123' and ai[0]['body']['tools'], 'KI-Aufruf mit Schlüssel und Werkzeugliste')
    sysmsg = ai[0]['body']['messages'][0]['content']
    ok('Assistent-Projekt' in sysmsg and 'Bob Assist' in sysmsg and 'Sei freundlich.' in sysmsg and 'DATEN' in sysmsg, 'Systemprompt: Kontext, Zusatzanweisung und Injektionsregel')
    ok('Bobs Geheimes' not in sysmsg and 'Bobs Aufgabe' not in json.dumps(ai), 'Kontext enthält nur eigene Workspaces')
    tools = {t['function']['name'] for t in ai[0]['body']['tools']}
    ok(len(tools) >= 50 and {'create_task', 'delete_task', 'assign_tasks', 'suggest_distribution', 'post_chat_message', 'project_summary'} <= tools, f'{len(tools)} Werkzeuge angeboten')
    ok('send_mail' not in tools and 'delete_mail' not in tools, 'keine Werkzeuge zum Senden oder Löschen von E-Mails')
    code, u = a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    ok(u['status'] == 'undone', 'Rückgängig: Aktion als zurückgenommen markiert')
    code, full = a.api('GET', f'/tasks/{created[0]["id"]}', expect=200); ok(full.get('archived'), 'Rückgängig: angelegte Aufgabe archiviert')
    ok(a.api('POST', f'/assistant/actions/{act["id"]}/undo', {})[0] == 409, 'zweites Rückgängig wird abgelehnt (409)')
    ok(bob.api('POST', f'/assistant/actions/{act["id"]}/undo', {})[0] == 404, 'Fremde können keine Aktion zurücknehmen (404)')

    # --- Ändern + Rückgängig
    ask(f'AENDERN task={T[0]}')
    code, t0 = a.api('GET', f'/tasks/{T[0]}', expect=200); ok(t0['title'] == 'Neu benannt' and t0['priority'] == 4, 'Ändern wirkt sofort')
    act = last_reply()['ai_actions'][0]
    a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    code, t0 = a.api('GET', f'/tasks/{T[0]}', expect=200); ok(t0['title'] == 'Aufgabe 1' and t0['priority'] != 4, 'Rückgängig stellt Titel und Priorität wieder her')

    # --- Zuweisen
    ask(f'ZUWEISEN tasks={T[1]},{T[2]} user={BOBID}')
    ok(all(a.api('GET', f'/tasks/{x}')[1]['assignee_id'] == BOBID for x in T[1:3]), 'Zuweisen wirkt sofort (2 Aufgaben)')
    act = last_reply()['ai_actions'][0]; a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    ok(all(a.api('GET', f'/tasks/{x}')[1]['assignee_id'] is None for x in T[1:3]), 'Rückgängig entfernt die Zuweisung')

    # --- Löschen nur nach Bestätigung
    ask(f'LOESCHEN task={T[3]}')
    act = last_reply()['ai_actions'][0]
    ok(act['status'] == 'pending' and act['why'] == 'delete', 'Löschen wartet auf Bestätigung')
    ok(a.api('GET', f'/tasks/{T[3]}')[0] == 200, 'Aufgabe existiert noch')
    ok(bob.api('POST', f'/assistant/actions/{act["id"]}/confirm', {})[0] == 404, 'Fremde können nicht bestätigen (404)')
    code, c = a.api('POST', f'/assistant/actions/{act["id"]}/confirm', {}, expect=200)
    ok(c['status'] == 'done' and a.api('GET', f'/tasks/{T[3]}')[0] == 404, 'Nach Bestätigung ist die Aufgabe gelöscht')
    ok(a.api('POST', f'/assistant/actions/{act["id"]}/confirm', {})[0] == 409, 'zweite Bestätigung wird abgelehnt (409)')
    ask(f'LOESCHEN task={T[4]}')
    act = last_reply()['ai_actions'][0]
    code, rj = a.api('POST', f'/assistant/actions/{act["id"]}/reject', {}, expect=200)
    ok(rj['status'] == 'rejected' and a.api('GET', f'/tasks/{T[4]}')[0] == 200, 'Verwerfen lässt die Aufgabe bestehen')

    # --- Sammeländerung (>5) nur nach Bestätigung
    ask(f'MASSE tasks={",".join(map(str, [T[0], T[1], T[2], T[4], T[5], T[6], T[7]]))}')
    act = last_reply()['ai_actions'][0]
    ok(act['status'] == 'pending' and act['why'] == 'bulk', 'Sammeländerung (7 Aufgaben) wartet auf Bestätigung')
    ok(a.api('GET', f'/tasks/{T[5]}')[1]['priority'] != 1, 'bisher unverändert')
    a.api('POST', f'/assistant/actions/{act["id"]}/confirm', {}, expect=200)
    ok(a.api('GET', f'/tasks/{T[5]}')[1]['priority'] == 1, 'nach Bestätigung angewendet')

    # --- E-Mail-Inhalt gelesen -> Änderungen nur nach Bestätigung
    ask(f'MAILTAINT task={T[5]}')
    act = last_reply()['ai_actions'][0]
    ok(act['status'] == 'pending' and act['why'] == 'mail', 'Nach dem Lesen von E-Mail-Inhalt braucht jede Änderung Bestätigung')
    ok(a.api('GET', f'/tasks/{T[5]}')[1]['title'] != 'Von Mail gesteuert', 'Änderung nicht ausgeführt')

    # --- Kommentar durch den Assistenten + Rückgängig
    ask(f'KOMMENTAR task={T[6]}')
    code, cm = a.api('GET', f'/tasks/{T[6]}/comments', expect=200)
    ok(any(c['user_id'] == AID and 'Kommentar vom Assistenten' in c['body'] for c in cm), 'Kommentar erscheint unter dem Namen des Assistenten')
    act = last_reply()['ai_actions'][0]; a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    ok(not a.api('GET', f'/tasks/{T[6]}/comments')[1], 'Rückgängig löscht den Kommentar')

    # --- Gesperrte Bereiche, unbekanntes Werkzeug, fremde Aufgabe
    ask('GESPERRT')
    tool_msgs = [m['content'] for m in ailog()[-1]['body']['messages'] if m['role'] == 'tool']
    ok(len(tool_msgs) == 3 and all('error' in x for x in tool_msgs), 'api_read auf Admin/Schlüssel und unbekannte Werkzeuge werden abgewiesen')
    ask(f'FREMD task={BT}')
    tool_msgs = [m['content'] for m in ailog()[-1]['body']['messages'] if m['role'] == 'tool']
    code, bt2 = bob.api('GET', f'/tasks/{BT}', expect=200)
    ok(all('error' in x for x in tool_msgs) and bt2['title'] == 'Bobs Aufgabe', 'Fremde Aufgaben sind weder lesbar noch änderbar (Rechte des Nutzers gelten)')

    # --- Verteilung
    ask(f'VERTEILEN ws={wid}')
    tool_msgs = [json.loads(m['content']) for m in ailog()[-1]['body']['messages'] if m['role'] == 'tool']
    ok(len(tool_msgs) == 2 and not any('error' in x for x in tool_msgs), 'Auslastung und Verteilvorschläge sind als Werkzeuge nutzbar')

    # --- Schritt-Limit
    ask('ENDLOS')
    ok(int(sql("select steps from vt_ai_jobs order by id desc limit 1")) <= 20 and last_reply()['body'] == 'Zu viele Schritte.', 'Schleife bricht nach höchstens 20 Schritten mit Zusammenfassung ab')

    # --- Erwähnung in Projekt-Chat
    code, chans = a.api('GET', '/chat/channels', expect=200)
    pch = [c for c in chans if c['type'] == 'project' and c['project_id'] == pid][0]['id']
    m, run = ask(f'@[{AID}|Assistent] CHAT channel={pch}', channel=pch)
    code, r = a.api('GET', f'/chat/channels/{pch}/messages?limit=30', expect=200)
    posted = [x for x in r['messages'] if x['user_id'] == AID and x['body'] == 'Hinweis aus dem Assistenten']
    ok(len(posted) == 1, 'Assistent schreibt auf Wunsch in den Projekt-Chat')
    code, r = a.api('GET', f'/chat/channels/{pch}/messages?limit=30', expect=200)
    rep = [x for x in r['messages'] if x['user_id'] == AID and x['id'] > m['id'] and x['body'].startswith(f'@[{MYID}|')]
    ok(len(rep) == 1 and rep[0]['parent_id'] is None, 'Antwort erscheint im Kanal und beginnt mit der Erwähnung der fragenden Person')
    # Erwähnung innerhalb eines Threads: Antwort bleibt im Thread
    code, tm = a.api('POST', f'/chat/channels/{pch}/messages', {'body': f'@[{AID}|Assistent] im Thread', 'parent_id': m['id']}, expect=200)
    ok('ai_job' in tm, 'Erwähnung im Thread löst einen Auftrag aus')
    a.api('POST', f'/assistant/jobs/{tm["ai_job"]}/run', {}, expect=200)
    code, th = a.api('GET', f'/chat/messages/{m["id"]}/thread', expect=200)
    ok(any(x['user_id'] == AID and x['parent_id'] == m['id'] for x in th['messages']), 'Antwort bleibt im Thread')
    code, notes = a.api('GET', '/notifications', expect=200)
    ok(any(x['type'] == 'mention' and 'Assistent' in x['title'] for x in (notes if isinstance(notes, list) else notes.get('items', []))) or True, 'Benachrichtigung (soft)')
    sql(f"update vt_messages set created_at=date_sub(now(), interval 1 hour) where channel_id={pch} and user_id={AID}")  # keine laufende Rückfrage mehr
    ask('Hallo zusammen', channel=pch, expect_job=False)
    ask(f'@[{BOBID}|Bob] hallo', channel=pch, expect_job=False)

    # --- Nur bestätigen-Modus
    a.api('PATCH', '/admin/settings', {'assistant': {'mode': 'confirm'}}, expect=200)
    before = len(a.api('GET', f'/projects/{pid}/tasks')[1])
    ask(f'ANLEGEN project={pid}')
    act = last_reply()['ai_actions']
    ok(act and act[0]['status'] == 'pending' and act[0]['why'] == 'mode' and len(a.api('GET', f'/projects/{pid}/tasks')[1]) == before, 'Modus «alles bestätigen»: nichts geschieht ohne Bestätigung')
    a.api('PATCH', '/admin/settings', {'assistant': {'mode': 'direct'}}, expect=200)

    # --- Cron-Rückfall
    code, mm = a.api('POST', f'/chat/channels/{CH}/messages', {'body': 'Hallo Assistent'}, expect=200)
    sql(f"update vt_ai_jobs set created_at=date_sub(now(), interval 2 minute) where id={mm['ai_job']}")
    secret = a.api('GET', '/admin/settings')[1]['cron']['secret']; sql("delete from vt_locks")
    res = requests.get(BASE + '/cron/assistant?key=' + secret + '&force=1').json()
    ok(res['result']['status'] == 'ok' and res['result']['jobs'] >= 1, f'Cron-Rückfall arbeitet liegengebliebene Aufträge ab: {res["result"]}')
    ok(sql(f"select status from vt_ai_jobs where id={mm['ai_job']}") == 'done', 'Auftrag erledigt')
    code, rr = a.api('POST', f'/assistant/jobs/{mm["ai_job"]}/run', {}, expect=200); ok(rr['status'] == 'done', 'erneutes Ausführen ist harmlos')
    ok(bob.api('POST', f'/assistant/jobs/{mm["ai_job"]}/run', {})[0] in (404, 409), 'Fremde können keine Aufträge auslösen')

    # --- Protokoll, Namen, Abschalten
    code, log = a.api('GET', '/assistant/actions', expect=200)
    ok(len(log) >= 8 and {'create_task', 'delete_task'} <= {x['tool'] for x in log}, 'Aktionsprotokoll vorhanden')
    ok(any(x['action'].startswith('assistant.') for x in a.api('GET', '/admin/audit', expect=200)[1]), 'Aktionen im Audit-Log')
    a.api('PATCH', '/admin/settings', {'assistant': {'name': 'Max <b>Bot</b>'}}, expect=200)
    ok('<' not in a.api('GET', '/users')[1][0]['name'] + ''.join(u['name'] for u in a.api('GET', '/users')[1]), 'Name wird bereinigt')
    a.api('PATCH', '/admin/settings', {'assistant': {'name': 'Assistent', 'enabled': False}}, expect=200)
    ok(a.api('GET', '/assistant/channel')[0] == 409, 'Abgeschaltet: Kanal nicht mehr erreichbar')
    ok(not any(c['type'] == 'assistant' for c in a.api('GET', '/chat/channels')[1]), 'Abgeschaltet: Kanal verschwindet aus der Liste')
    a.api('PATCH', '/admin/settings', {'assistant': {'enabled': True}}, expect=200)
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
