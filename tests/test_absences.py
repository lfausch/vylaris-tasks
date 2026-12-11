#!/usr/bin/env python3
"""Abwesenheiten: API, Rechte, Sichtbarkeit, Vertretung, Auslastung, Verteil-Vorschläge, Assistenten-Werkzeuge."""
import sys, os, re, json, subprocess, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from datetime import date, timedelta
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql('delete from vt_absences')
subprocess.run('pkill -f fake_servers.py; pkill -f fake_ai_tools.py', shell=True); time.sleep(0.5)
srv = subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), 'fake_ai_tools.py')]); time.sleep(1.0)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)
def wd(i):  # i-ter Werktag ab morgen
    d = date.today(); c = 0
    while True:
        d += timedelta(days=1)
        if d.weekday() < 5:
            c += 1
            if c == i: return d
try:
    a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
    code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']; AID = me['id']
    code, ws = a.api('POST', '/workspaces', {'name': 'Zeit-Abwesenheits-WS'}, expect=200); wid = ws['id']
    pid = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'AP'}, expect=200)[1]['id']
    def invite(tag):
        mail = f'{tag}{int(time.time())}@example.test'
        a.api('POST', '/invitations', {'email': mail, 'workspace_id': wid}, expect=200)
        inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(mail))).group(1)
        c = Client(); r = c.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
        c.s.post(inv, data={'_csrf': tok, 'name': tag.capitalize() + ' Abw'}, allow_redirects=False)
        code, m = c.api('GET', '/me', expect=200); c.csrf = m['csrf']; return c, m['id']
    bob, BID = invite('bob'); cleo, CID = invite('cleo')
    # Aussenstehende: eigener Workspace, teilt nichts mit den anderen
    out, OID = invite('olaf')
    sql(f'delete from vt_workspace_members where user_id={OID}')
    ow = out.api('POST', '/workspaces', {'name': 'Olaf privat'}, expect=200)[1]['id']

    d1, d2 = wd(1), wd(5)
    code, ab = a.api('POST', '/absences', {'type': 'sick', 'start_date': str(d1), 'end_date': str(d2), 'note': 'Arzttermin', 'substitute_id': BID}, expect=200)
    ok(ab['user_id'] == AID and ab['substitute_id'] == BID and ab['type'] == 'sick', 'Abwesenheit mit Vertretung angelegt')
    code, notes = bob.api('GET', '/notifications', expect=200)
    items = notes if isinstance(notes, list) else notes.get('items', [])
    ok(any('Vertretung' in (x.get('title') or '') for x in items), 'Vertretung wird benachrichtigt')
    # Validierung
    for body, m in [({'start_date': 'kaputt', 'end_date': str(d2)}, 'ungültiges Datum'), ({'start_date': str(d2), 'end_date': str(d1)}, 'Ende vor Beginn'), ({'type': 'x', 'start_date': str(d1), 'end_date': str(d2)}, 'ungültige Art'),
                    ({'start_date': str(d1), 'end_date': str(d2), 'substitute_id': AID}, 'Vertretung ist man nicht selbst'), ({'start_date': str(d1), 'end_date': str(d2), 'substitute_id': OID}, 'Vertretung muss Workspace teilen'),
                    ({'start_date': '2026-01-01', 'end_date': '2028-12-31'}, 'zu lange Abwesenheit')]:
        ok(a.api('POST', '/absences', body)[0] == 422, f'{m} wird abgelehnt (422)')
    # Sichtbarkeit
    rng = {'from': str(d1), 'to': str(d2)}
    code, lst = bob.api('GET', f'/absences?from={d1}&to={d2}', expect=200)
    x = [i for i in lst if i['id'] == ab['id']][0]
    ok(x['type'] == 'other' and x['note'] is None and not x['editable'], 'Mitglieder sehen Krankheit als «Sonstiges», ohne Notiz, nicht änderbar')
    code, lst = a.api('GET', f'/absences?from={d1}&to={d2}', expect=200)
    x = [i for i in lst if i['id'] == ab['id']][0]
    ok(x['type'] == 'sick' and x['note'] == 'Arzttermin' and x['editable'], 'Die Person selbst sieht Art und Notiz')
    ok(not any(i['id'] == ab['id'] for i in out.api('GET', f'/absences?from={d1}&to={d2}', expect=200)[1]), 'Ohne gemeinsamen Workspace ist nichts sichtbar')
    ok(out.api('GET', f'/absences?user_id={AID}')[0] == 404, 'Abfrage einer fremden Person ohne Workspace: 404')
    ok(a.api('GET', f'/absences?workspace_id={ow}')[0] == 404, 'Fremder Workspace: 404')
    ok(a.api('GET', '/absences?from=2020-01-01&to=2026-01-01')[0] == 422, 'Zeitraum über einem Jahr wird abgelehnt')
    sh = [u['id'] for u in bob.api('GET', '/users?shared=1', expect=200)[1]]
    ok(AID in sh and CID in sh and BID not in sh and OID not in sh, 'Vertretungsliste (shared=1) enthält nur Personen aus gemeinsamen Workspaces, nicht sich selbst')
    # Rechte
    ok(bob.api('POST', '/absences', {'user_id': AID, 'start_date': str(d1), 'end_date': str(d2)})[0] == 403, 'Normale Nutzer tragen nichts für andere ein (403)')
    ok(bob.api('PATCH', f'/absences/{ab["id"]}', {'note': 'x'})[0] == 404 and bob.api('DELETE', f'/absences/{ab["id"]}')[0] == 404, 'Fremde ändern oder löschen nichts (404)')
    code, ab2 = a.api('POST', '/absences', {'user_id': BID, 'type': 'vacation', 'start_date': str(wd(8)), 'end_date': str(wd(9))}, expect=200)
    ok(ab2['user_id'] == BID, 'Admins tragen für andere Personen ein')
    code, up = a.api('PATCH', f'/absences/{ab["id"]}', {'type': 'training', 'note': 'Kurs'}, expect=200)
    ok(up['type'] == 'training' and up['start_date'] == str(d1), 'Ändern: nur gesendete Felder, Rest bleibt')

    # --- Auslastung
    sql('delete from vt_rate_limits')
    def mk(title, uid, minutes): return a.api('POST', f'/projects/{pid}/tasks', {'title': title, 'assignee_id': uid, 'estimate_minutes': minutes}, expect=200)[1]['id']
    for i in range(3): mk(f'Cleo {i}', CID, 600)
    for i in range(3): mk(f'Bob {i}', BID, 600)
    code, wl = a.api('GET', f'/workspaces/{wid}/workload', expect=200)
    w = {u['id']: u for u in wl}
    ok(w[CID]['capacity_minutes'] == 40 * 60 * 2 and w[CID]['absent_days'] == 0 and not w[CID]['absent_now'], 'ohne Abwesenheit volle Kapazität')
    ok(w[AID]['absent_days'] == 5 and w[AID]['capacity_minutes'] < 40 * 60 * 2, 'Abwesende Werktage verringern die Kapazität')
    # Bob: ganze 2 Wochen abwesend
    sql(f'delete from vt_absences where user_id={BID}')
    code, _ = a.api('POST', '/absences', {'user_id': BID, 'start_date': str(date.today() - timedelta(days=1)), 'end_date': str(date.today() + timedelta(days=20))}, expect=200)
    code, wl = a.api('GET', f'/workspaces/{wid}/workload', expect=200); w = {u['id']: u for u in wl}
    ok(w[BID]['capacity_minutes'] == 0 and w[BID]['absent_now'] and w[BID]['absent_until'] == str(date.today() + timedelta(days=20)) and w[BID]['level'] == 'over', 'Durchgehend abwesend: Kapazität 0, abwesend bis angezeigt, überlastet')
    code, mem = a.api('GET', f'/workspaces/{wid}/meta', expect=200)
    ok([m for m in mem['members'] if m['id'] == BID][0]['absent_until'] == str(date.today() + timedelta(days=20)), 'Mitgliederliste enthält «abwesend bis» (für Hinweise bei der Zuweisung)')
    # Vorschläge
    for i in range(4): a.api('POST', f'/projects/{pid}/tasks', {'title': f'Frei {i}', 'estimate_minutes': 60}, expect=200)
    code, sg = a.api('GET', f'/workspaces/{wid}/distribution/suggest', expect=200)
    ok(sg['suggestions'] and all(s['assignee_id'] != BID for s in sg['suggestions']), 'Verteil-Vorschläge übergehen durchgehend Abwesende')
    code, sg = a.api('GET', f'/workspaces/{wid}/distribution/suggest?rebalance=1', expect=200)
    ok(any(s.get('from_id') == BID for s in sg['suggestions']) and all(s['assignee_id'] != BID for s in sg['suggestions']), 'Ausgleich verlagert Aufgaben von Abwesenden zu anderen')

    # --- Assistent
    a.api('PATCH', '/admin/settings', {'ai': {'enabled': False, 'endpoint': 'http://127.0.0.1:2199/v1', 'model': 'test-modell', 'key': 'k'}, 'assistant': {'enabled': True}}, expect=200)
    code, ch = a.api('GET', '/assistant/channel', expect=200)
    def ask(text):
        sql('delete from vt_rate_limits')
        code, m = a.api('POST', f'/chat/channels/{ch["id"]}/messages', {'body': text}, expect=200)
        a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
        return [x for x in a.api('GET', f'/chat/channels/{ch["id"]}/messages?limit=6', expect=200)[1]['messages']][-1]
    s1, s2 = wd(30), wd(31)
    r = ask(f'ABSNEU von {s1} bis {s2} user={CID}')
    act = r['ai_actions'][0]
    ok(act['tool'] == 'create_absence' and act['status'] == 'done', 'Assistent trägt Abwesenheit ein')
    ids = [i for i in sql(f"select id from vt_absences where user_id={AID} and start_date='{s1}'").split()]
    ok(len(ids) == 1, 'Eintrag liegt in der Datenbank')
    r = ask('ABSLIST')
    ok('Das sind die Abwesenheiten' in r['body'] and not r.get('ai_actions'), 'Assistent listet Abwesenheiten (lesend, ohne Aktionskarte)')
    a.api('POST', f'/assistant/actions/{act["id"]}/undo', {}, expect=200)
    ok(sql(f"select count(*) from vt_absences where user_id={AID} and start_date='{s1}'") == '0', 'Rückgängig entfernt den Eintrag')
    code, ab3 = a.api('POST', '/absences', {'start_date': str(s1), 'end_date': str(s2)}, expect=200)
    r = ask(f'ABSDEL abs={ab3["id"]}')
    dact = r['ai_actions'][0]
    ok(dact['status'] == 'pending' and sql(f'select count(*) from vt_absences where id={ab3["id"]}') == '1', 'Löschen wartet auf Bestätigung')
    a.api('POST', f'/assistant/actions/{dact["id"]}/confirm', {}, expect=200)
    ok(sql(f'select count(*) from vt_absences where id={ab3["id"]}') == '0', 'Nach Bestätigung gelöscht')
    a.api('POST', f'/assistant/actions/{dact["id"]}/undo', {}, expect=200)
    ok(sql(f"select count(*) from vt_absences where user_id={AID} and start_date='{s1}'") == '1', 'Rückgängig stellt die Abwesenheit wieder her')
    # Löschen
    ok(a.api('DELETE', f'/absences/{ab["id"]}', expect=200)[0] == 200 and not any(i['id'] == ab['id'] for i in a.api('GET', f'/absences?from={d1}&to={d2}')[1]), 'Löschen entfernt den Eintrag')
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
