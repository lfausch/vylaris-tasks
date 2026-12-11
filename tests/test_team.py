#!/usr/bin/env python3
"""Aufgabenverteilung: Auslastung je Person, Verteilvorschläge, Überlastung ausgleichen, Sammelzuweisung, Rechte."""
import sys, os, re, time, json, subprocess
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-e', 'delete from vt_rate_limits'])
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)

a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']; AID = me['id']
code, ws = a.api('POST', '/workspaces', {'name': 'Team-Test'}, expect=200); wid = ws['id']
code, pr = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'Team-Projekt'}, expect=200); pid = pr['id']
BOB = f'team{int(time.time())}@example.test'
a.api('POST', '/invitations', {'email': BOB, 'workspace_id': wid}, expect=200)
inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob Team'}, allow_redirects=False)
code, bme = bob.api('GET', '/me', expect=200); bob.csrf = bme['csrf']; BID = bme['id']
outsider = Client()

mine = [a.api('POST', f'/projects/{pid}/tasks', {'title': f'Admin {i}', 'assignee_id': AID, 'estimate_minutes': 1440}, expect=200)[1]['id'] for i in range(5)]
free = [a.api('POST', f'/projects/{pid}/tasks', {'title': f'Offen {i}', 'estimate_minutes': 120, 'priority': 3 - i}, expect=200)[1]['id'] for i in range(3)]

code, wl = a.api('GET', f'/workspaces/{wid}/workload', expect=200)
by = {x['id']: x for x in wl}
ok(by[AID]['open'] == 5 and by[AID]['planned_minutes'] == 7200 and by[AID]['load_pct'] == 150 and by[AID]['level'] == 'over', 'Admin ist mit 150 Prozent überlastet')
ok(by[BID]['open'] == 0 and by[BID]['level'] == 'free' and by[BID]['capacity_hours'] == 40, 'Bob hat freie Kapazität (40 Stunden Standard)')
ok(bob.api('GET', f'/workspaces/{wid}/workload')[0] == 200, 'Mitglieder sehen die Auslastung')
ok(outsider.api('GET', f'/workspaces/{wid}/workload')[0] == 401, 'ohne Anmeldung kein Zugriff')
code, other = a.api('POST', '/workspaces', {'name': 'Fremd'}, expect=200)
ok(bob.api('GET', f'/workspaces/{other["id"]}/workload')[0] == 404, 'Nichtmitglieder erhalten 404')

code, sg = a.api('GET', f'/workspaces/{wid}/distribution/suggest', expect=200)
s = sg['suggestions']
ok(len(s) == 3 and all(x['assignee_id'] == BID and x['from_id'] is None for x in s), 'Nicht zugewiesene Aufgaben gehen an die Person mit der geringsten Auslastung')
ok(s[0]['priority'] >= s[-1]['priority'], 'Wichtigste Aufgaben zuerst')
ok(all(x['load_after_pct'] > 0 for x in s) and any(l['id'] == BID and l['after_pct'] > 0 for l in sg['load']), 'Auslastung nach Verteilung wird mitgeliefert')
code, rb = a.api('GET', f'/workspaces/{wid}/distribution/suggest?rebalance=1', expect=200)
moved = [x for x in rb['suggestions'] if x['from_id'] == AID]
ok(len(moved) >= 1 and all(x['assignee_id'] == BID for x in moved), 'Ausgleichen schlägt vor, Aufgaben von der überlasteten Person abzugeben')
adm = [l for l in rb['load'] if l['id'] == AID][0]
ok(adm['after_pct'] < adm['before_pct'], f'Auslastung der überlasteten Person sinkt ({adm["before_pct"]} auf {adm["after_pct"]} Prozent)')
ok(a.api('GET', f'/workspaces/{wid}/distribution/suggest?project_id={pid}', expect=200)[1]['suggestions'] != [], 'Filter nach Projekt')
ok(a.api('GET', f'/workspaces/{wid}/distribution/suggest?project_id=999999')[0] in (404, 422), 'unbekanntes Projekt wird abgelehnt')

# Sammelzuweisung wie auf der Teamseite
code, _ = a.api('POST', '/tasks/bulk', {'ids': [x['task_id'] for x in s], 'changes': {'assignee_id': BID}}, expect=200)
ok(all(a.api('GET', f'/tasks/{t}')[1]['assignee_id'] == BID for t in free), 'Sammelzuweisung übernimmt alle Vorschläge')
code, wl = a.api('GET', f'/workspaces/{wid}/workload', expect=200); by = {x['id']: x for x in wl}
ok(by[BID]['open'] == 3 and by[BID]['planned_minutes'] == 360, 'Auslastung aktualisiert sich')
# Ziehen = Verschieben mit neuer Zuständigkeit
code, _ = a.api('POST', f'/tasks/{mine[0]}/move', {'assignee_id': BID}, expect=200)
ok(a.api('GET', f'/tasks/{mine[0]}')[1]['assignee_id'] == BID, 'Ziehen auf eine andere Person weist neu zu')
code, _ = a.api('POST', f'/tasks/{mine[0]}/move', {'assignee_id': None}, expect=200)
ok(a.api('GET', f'/tasks/{mine[0]}')[1]['assignee_id'] is None, 'Ziehen in «nicht zugewiesen» entfernt die Zuweisung')
# Kapazität im Profil
code, _ = bob.api('PATCH', '/me', {'prefs': {'capacity_hours': 100}}, expect=200)
ok(bob.api('GET', f'/workspaces/{wid}/workload')[1][0]['capacity_hours'] in (40, 80) and [x for x in bob.api('GET', f'/workspaces/{wid}/workload')[1] if x['id'] == BID][0]['capacity_hours'] == 80, 'Kapazität im Profil wird auf höchstens 80 Stunden begrenzt')
code, _ = bob.api('PATCH', '/me', {'prefs': {'capacity_hours': 20}}, expect=200)
ok([x for x in a.api('GET', f'/workspaces/{wid}/workload')[1] if x['id'] == BID][0]['capacity_hours'] == 20, 'Kapazität wirkt in der Auslastung der Anderen')
# Seite
r = a.page(f'/w/{wid}/team'); ok(r.status_code == 200 and 'teamPage' in r.text, 'Teamseite wird ausgeliefert')
ok(outsider.page(f'/w/{wid}/team', allow_redirects=False).status_code in (302, 401), 'Teamseite ohne Anmeldung nicht erreichbar')
print(f'\nALLE {n} CHECKS BESTANDEN')
