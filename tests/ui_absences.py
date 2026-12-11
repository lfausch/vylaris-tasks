#!/usr/bin/env python3
"""Seite Abwesenheiten: eintragen, im Team-Kalender sehen, Hinweis in Team-Ansicht und Zuweisung, löschen."""
import subprocess, sys, os, re, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from datetime import date, timedelta
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql('delete from vt_absences')
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
AID = a.api('GET', '/me', expect=200)[1]['id']
wid = a.api('POST', '/workspaces', {'name': 'Zeit-UI-Abwesend'}, expect=200)[1]['id']
pid = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'UA'}, expect=200)[1]['id']
TS = int(time.time()); BOB = f'uiabs{TS}@example.test'; BNAME = f'Bob F{TS}'
a.api('POST', '/invitations', {'email': BOB, 'workspace_id': wid}, expect=200)
inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
bob.s.post(inv, data={'_csrf': tok, 'name': BNAME}, allow_redirects=False); bm = bob.api('GET', '/me')[1]; BID = bm['id']; bob.csrf = bm['csrf']
T = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Ferienaufgabe', 'assignee_id': AID}, expect=200)[1]['id']
today = date.today()
bob.api('POST', '/absences', {'start_date': str(today), 'end_date': str(today + timedelta(days=9)), 'type': 'vacation'}, expect=200)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1360, 'height': 880}).new_page()
    errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    pg.click('nav a:has-text("Abwesenheiten")'); pg.wait_for_selector('h1:has-text("Abwesenheiten")')
    pg.wait_for_selector('table td:has-text("' + BNAME + '")', timeout=8000)
    ok(pg.locator('tbody tr').count() == 1, 'Team-Kalender zeigt die Abwesenheit von Bob')
    ok(pg.locator('tbody tr td div[title*="Urlaub"]').count() >= 5, 'Urlaubstage sind im Kalender markiert')
    pg.click('button:has-text("Abwesenheit eintragen")'); pg.wait_for_selector('.modal:has-text("Erster Tag")')
    pg.click('.modal button:has-text("Krank")')
    pg.fill('.modal input[type=date] >> nth=0', str(today + timedelta(days=14))); pg.fill('.modal input[type=date] >> nth=1', str(today + timedelta(days=16)))
    pg.select_option('.modal label:has-text("Vertretung") + select', label=BNAME)
    pg.fill('.modal textarea', 'Arzt'); pg.click('.modal button:has-text("Speichern")'); pg.wait_for_timeout(1200); pg.screenshot(path='/tmp/ui-abs-save.png')
    ok(sql(f"select count(*) from vt_absences where user_id={AID} and type='sick' and note='Arzt'") == '1', 'Eintragen über den Dialog speichert Art, Daten, Notiz')
    ok(pg.locator('tbody tr').count() == 2 and pg.locator('text=Krank').count() >= 1, 'Eigene Zeile erscheint, Liste «Meine Abwesenheiten» zeigt den Eintrag')
    pg.screenshot(path='/tmp/ui-absences.png')
    # Team-Seite
    pg.goto(BASE + f'/w/{wid}/team'); pg.wait_for_selector('text=' + BNAME + '')
    ok(pg.locator('text=abwesend bis').count() >= 1, 'Team-Ansicht zeigt «abwesend bis» bei Bob')
    # Zuweisung
    pg.goto(BASE + f'/w/{wid}/p/{pid}?task={T}'); pg.wait_for_selector('aside.drawer textarea', timeout=10000); pg.wait_for_timeout(500)
    ok('abwesend bis' in pg.locator('aside.drawer select option:has-text("' + BNAME + '")').first.inner_text(), 'Auswahl der zuständigen Person nennt die Abwesenheit')
    # Löschen
    pg.goto(BASE + '/absences'); pg.wait_for_selector('text=Meine Abwesenheiten'); pg.wait_for_timeout(500)
    pg.click('section .divide-y > div:has-text("Arzt") button[aria-label="Löschen"]'); pg.wait_for_selector('[role=dialog]:has-text("Abwesenheit löschen?"), [role=alertdialog]'); pg.screenshot(path='/tmp/ui-abs-del.png'); pg.click('[role=dialog]:has-text("Abwesenheit löschen?") button.btn-danger'); pg.wait_for_timeout(1000)
    ok(sql(f'select count(*) from vt_absences where user_id={AID}') == '0' and sql(f'select count(*) from vt_absences where user_id={BID}') == '1', 'Löschen mit Bestätigung entfernt genau den gewählten Eintrag')
    ok(not errs, f'keine Konsolenfehler: {errs[:3]}')
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
