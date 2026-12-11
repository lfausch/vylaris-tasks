#!/usr/bin/env python3
"""Integrationstests: Auth/Magic Link, Workspaces, Isolation, Projekte, Aufgaben, Abhängigkeiten, Vorlagen, Chat, API-Keys."""
import sys, time, re, json
sys.path.insert(0, __import__('os').path.dirname(__file__))
from lib import *

ok = 0
def check(cond, msg):
    global ok
    if not cond: print('FEHLER:', msg); sys.exit(1)
    ok += 1; print('  ok -', msg)

ADMIN = 'admin@example.test'
BOB = f'bob{int(time.time())}@example.test'
print('== Authentifizierung / Magic Link')
a = Client()
check(a.api('GET', '/me')[0] == 401, 'API ohne Anmeldung liefert 401')
link = login(a, ADMIN)
r = a.s.get(link)
check(r.status_code == 200 and 'name="token"' in r.text, 'GET auf Magic Link zeigt nur Bestätigungsseite')
r = consume(a, link)
check(r.status_code == 302, 'POST löst Magic Link ein und leitet weiter')
code, me = a.api('GET', '/me'); a.csrf = me['csrf']
check(code == 200 and me['email'] == ADMIN and me['is_admin'], 'Sitzung aktiv, erster Benutzer ist Administrator')
r = Client().s.get(link)
check('name="token"' not in r.text and ('verwendet' in r.text or 'abgelaufen' in r.text), 'Magic Link ist nur einmal verwendbar')
c3 = Client(); r = c3.s.get(BASE + '/auth/verify?token=' + 'A' * 43); check('verwendet' in r.text or 'ungültig' in r.text.lower() or 'abgelaufen' in r.text, 'ungültiger Token wird abgelehnt')
# CSRF
code, _ = a.api('POST', '/workspaces', {'name': 'X'}, headers={'X-CSRF-Token': 'falsch'}); check(code == 419, 'falsches CSRF-Token wird abgelehnt (419)')

print('== Workspace + Projekt + Aufgaben')
code, ws = a.api('POST', '/workspaces', {'name': 'Marketing', 'color': '#10b981'}, expect=200); wid = ws['id']
code, meta = a.api('GET', f'/workspaces/{wid}/meta', expect=200)
check(len(meta['statuses']) == 7 and meta['statuses'][0]['name'] == 'Offen', 'Standard-Status wurden angelegt')
st = {s['name']: s['id'] for s in meta['statuses']}
code, p = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'Website Relaunch', 'start_date': '2026-12-01', 'end_date': '2027-01-31'}, expect=200); pid = p['id']
code, t1 = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Konzept', 'priority': 3, 'due_date': '2026-12-20'}, expect=200)
code, t2 = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Umsetzung', 'due_date': '2026-12-30'}, expect=200)
code, s1 = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Wireframes', 'parent_id': t1['id']}, expect=200)
code, s2 = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Texte', 'parent_id': t1['id']}, expect=200)
code, s3 = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Feinheiten', 'parent_id': s2['id']}, expect=200)
code, _ = a.api('POST', f'/projects/{pid}/tasks', {'title': ''}); check(code == 422, 'leerer Titel wird abgelehnt')
code, _ = a.api('POST', f'/projects/{pid}/tasks', {'title': 'x', 'start_date': '2026-12-10', 'due_date': '2026-12-01'}) ; 
# Abhängigkeit: Umsetzung wartet auf Konzept
a.api('POST', f'/tasks/{t2["id"]}/dependencies', {'depends_on_id': t1['id']}, expect=200)
code, r = a.api('POST', f'/tasks/{t1["id"]}/dependencies', {'depends_on_id': t2['id']}); check(code == 422, 'Abhängigkeitszyklus wird verhindert')
code, r = a.api('PATCH', f'/tasks/{t2["id"]}', {'status_id': st['Erledigt']}); check(code == 409, 'blockierte Aufgabe kann nicht abgeschlossen werden')
code, r = a.api('POST', f'/tasks/{s3["id"]}/move', {'parent_id': t1['id']}); check(code == 200, 'Aufgabe verschieben')
code, r = a.api('POST', f'/tasks/{t1["id"]}/move', {'parent_id': s3['id']}); check(code == 422, 'Verschieben in eigenen Nachfahren wird verhindert')
# Fortschritt
a.api('PATCH', f'/tasks/{s1["id"]}', {'status_id': st['Erledigt']}, expect=200)
code, tasks = a.api('GET', f'/projects/{pid}/tasks', expect=200)
byid = {t['id']: t for t in tasks}
check(byid[s1['id']]['progress'] == 100 and byid[t1['id']]['progress'] == 33, f"Fortschritt wird automatisch berechnet (Eltern={byid[t1['id']]['progress']}%)")
a.api('PATCH', f'/tasks/{s2["id"]}', {'status_id': st['Erledigt']}, expect=200); a.api('PATCH', f'/tasks/{s3["id"]}', {'status_id': st['Erledigt']}, expect=200)
a.api('PATCH', f'/tasks/{t1["id"]}', {'status_id': st['Erledigt']}, expect=200)
code, r = a.api('PATCH', f'/tasks/{t2["id"]}', {'status_id': st['In Bearbeitung']}); check(code == 200, 'Nachfolger nach Abschluss des Vorgängers startbar')
# Checkliste, Kommentar, Zeit
code, cl = a.api('POST', f'/tasks/{t2["id"]}/checklists', {'title': 'Go-Live'}, expect=200)
a.api('POST', f'/checklists/{cl["id"]}/items', {'text': 'DNS prüfen'}, expect=200)
code, c = a.api('POST', f'/tasks/{t2["id"]}/comments', {'body': '<p>Hallo <script>alert(1)</script><b>Welt</b></p>'}, expect=200)
code, cm = a.api('GET', f'/tasks/{t2["id"]}/comments', expect=200); check('<script' not in cm[0]['body'] and '<b>Welt</b>' in cm[0]['body'], 'Kommentar wird gegen XSS bereinigt')
a.api('POST', f'/tasks/{t2["id"]}/time', {'minutes': 90, 'note': 'x'}, expect=200)
code, d = a.api('GET', f'/tasks/{t2["id"]}', expect=200); check(d['tracked_minutes'] == 90 and d['checklists'][0]['items'][0]['text'] == 'DNS prüfen', 'Zeiterfassung und Checkliste')
# Wiederholung
code, rt = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Wöchentlicher Bericht', 'due_date': '2026-12-14', 'recurrence': {'unit': 'week', 'interval': 1}}, expect=200)
a.api('PATCH', f'/tasks/{rt["id"]}', {'status_id': st['Erledigt']}, expect=200)
code, tasks = a.api('GET', f'/projects/{pid}/tasks', expect=200)
nxt = [t for t in tasks if t['title'] == 'Wöchentlicher Bericht' and not t['completed_at']]
check(len(nxt) == 1 and nxt[0]['due_date'] == '2026-12-21' and nxt[0]['recurrence'], 'wiederkehrende Aufgabe erzeugt Folgeinstanz (+1 Woche)')

print('== Vorlagen')
code, tpl = a.api('POST', f'/projects/{pid}/save-as-template', {'name': 'Web-Vorlage'}, expect=200)
code, p2 = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'Aus Vorlage', 'template_id': tpl['id'], 'start_date': '2027-02-01'}, expect=200)
code, t = a.api('GET', f'/projects/{p2["id"]}/tasks', expect=200)
titles = sorted(x['title'] for x in t)
check('Konzept' in titles and 'Feinheiten' in titles and len(t) >= 6, f'Projekt aus Vorlage enthält alle Aufgaben ({len(t)})')
dep = [x for x in t if x['title'] == 'Umsetzung'][0]; check(len(dep['depends_on']) == 1, 'Abhängigkeiten werden aus Vorlage übernommen')
code, d = a.api('POST', f'/templates/{tpl["id"]}/duplicate', expect=200); a.api('DELETE', f'/templates/{d["id"]}', expect=200)

print('== Workspace-Isolation und Einladung')
code, _ = a.api('POST', '/invitations', {'email': BOB}, expect=200)
mail = latest_mail(BOB); inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(mail)).group(1)
bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
r = bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob Beispiel'}, allow_redirects=False); check(r.status_code == 302, 'Registrierung über Einladung')
r = bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob2'}, allow_redirects=False); check('ungültig' in r.text.lower() or r.status_code != 302, 'Einladung ist nur einmal nutzbar')
code, me = bob.api('GET', '/me'); bob.csrf = me['csrf']
for path in [f'/workspaces/{wid}', f'/workspaces/{wid}/meta', f'/projects/{pid}', f'/projects/{pid}/tasks', f'/tasks/{t1["id"]}', f'/tasks/{t1["id"]}/comments', f'/workspaces/{wid}/projects', f'/workspaces/{wid}/activities']:
    check(bob.api('GET', path)[0] == 404, f'Fremder Benutzer kann {path} nicht lesen (404)')
for m, path, body in [('PATCH', f'/tasks/{t1["id"]}', {'title': 'Hack'}), ('DELETE', f'/projects/{pid}', None), ('POST', f'/projects/{pid}/tasks', {'title': 'x'}), ('POST', f'/workspaces/{wid}/members', {'email': 'x@y.ch'})]:
    check(bob.api(m, path, body)[0] == 404, f'Fremder Benutzer kann {m} {path} nicht ausführen')
code, ws_b = bob.api('GET', '/workspaces', expect=200); check(ws_b == [], 'Fremde Workspaces nicht in Liste')
code, mine = bob.api('GET', '/tasks', expect=200); check(mine == [], 'Meine Aufgaben enthält keine fremden Daten')
code, _ = bob.api('GET', '/admin/settings'); check(code == 403, 'Admin-Einstellungen nur für Administratoren')
# Mitglied hinzufügen -> Zugriff
a.api('POST', f'/workspaces/{wid}/members', {'email': BOB}, expect=200)
check(bob.api('GET', f'/projects/{pid}/tasks')[0] == 200, 'Nach Hinzufügen zum Workspace besteht Zugriff')
code, aaa = bob.api('PATCH', f'/tasks/{t2["id"]}', {'assignee_id': 1}); 

print('== Chat')
code, chans = a.api('GET', '/chat/channels', expect=200); types = [c['type'] for c in chans]
check('global' in types and 'workspace' in types and 'project' in types, 'Chat-Kanäle (global, Workspace, Projekt)')
g = [c for c in chans if c['type'] == 'global'][0]['id']; pc = [c for c in chans if c['type'] == 'project' and c['project_id'] == pid][0]['id']
code, m = a.api('POST', f'/chat/channels/{g}/messages', {'body': f'Hallo @[{me['id']}|Bob Beispiel] siehe #[{t2["id"]}|Umsetzung]'}, expect=200)
code, poll = bob.api('GET', f'/chat/channels/{g}/poll?after=0&wait=0', expect=200); check(any(x['id'] == m['id'] for x in poll['messages']), 'Nachricht kommt per Polling an')
check(str(t2['id']) in m['task_refs'], 'Aufgabenverweis wird aufgelöst')
code, n = bob.api('GET', '/notifications', expect=200); check(any('erwähnt' in x['title'] for x in n), 'Erwähnung erzeugt Benachrichtigung')
code, cnt = bob.api('GET', '/chat/unread', expect=200); check(cnt['total'] >= 1, 'ungelesene Nachrichten werden gezählt')
bob.api('POST', f'/chat/channels/{g}/read', {}, expect=200); check(bob.api('GET', '/chat/unread')[1]['total'] == 0, 'als gelesen markieren')
code, r = bob.api('POST', f'/chat/messages/{m["id"]}/reactions', {'reaction': 'like'}, expect=200); check(r['reactions'][0]['key'] == 'like', 'Emoji-Reaktion')
code, rep = a.api('POST', f'/chat/channels/{g}/messages', {'body': 'Antwort', 'parent_id': m['id']}, expect=200)
code, th = a.api('GET', f'/chat/messages/{m["id"]}/thread', expect=200); check(len(th['messages']) == 2, 'Thread')
check(a.api('PATCH', f'/chat/messages/{m["id"]}', {'body': 'bearbeitet'}, expect=200)[1]['edited'], 'Nachricht bearbeiten')
check(bob.api('PATCH', f'/chat/messages/{m["id"]}', {'body': 'x'})[0] == 403, 'fremde Nachricht nicht editierbar')
code, tk = a.api('POST', f'/chat/messages/{m["id"]}/task', {'project_id': pid}, expect=200); check(tk['task_id'] > 0, 'Aufgabe aus Nachricht erstellen')
code, s = a.api('GET', f'/chat/channels/{g}/search?q=bearbeitet', expect=200); check(len(s) == 1, 'Nachrichtensuche')
a.api('DELETE', f'/chat/messages/{m["id"]}', expect=200)
code, mm = a.api('GET', f'/chat/channels/{g}/messages', expect=200); check([x for x in mm['messages'] if x['id'] == m['id']][0]['deleted'], 'Nachricht löschen (weich)')
check(bob.api('GET', f'/chat/channels/{pc}/messages')[0] == 200, 'Mitglied sieht Projekt-Chat')
c_other = Client(); 

print('== API-Keys')
code, k = a.api('POST', '/api-keys', {'name': 'Test'}, expect=200); key = k['key']
api = Client(); h = {'Authorization': 'Bearer ' + key}
code, me2 = api.api('GET', '/me', headers=h); check(code == 200 and me2['email'] == ADMIN, 'API-Key authentifiziert ohne CSRF')
code, w = api.api('GET', '/workspaces', headers=h); check(code == 200 and len(w) >= 1, 'API: Workspaces lesen')
code, t = api.api('POST', f'/projects/{pid}/tasks', {'title': 'Via API'}, headers=h); check(code == 200, 'API: Aufgabe schreiben ohne CSRF-Token')
code, l = a.api('GET', f'/api-keys/{k["id"]}/log', expect=200); check(len(l) >= 3, 'Zugriffsprotokoll')
check(api.api('GET', '/me', headers={'Authorization': 'Bearer vt_falsch'})[0] == 401, 'ungültiger Key = 401')
a.api('DELETE', f'/api-keys/{k["id"]}', expect=200); check(api.api('GET', '/me', headers=h)[0] == 401, 'widerrufener Key = 401')
print(f'\nALLE {ok} PRÜFUNGEN BESTANDEN')
