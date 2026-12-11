#!/usr/bin/env python3
"""Teamseite: Spalten je Person, Aufgabe per Ziehen neu zuweisen, Verteil-Vorschläge übernehmen."""
import subprocess, sys, os, re, time, json
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-e', 'delete from vt_rate_limits'])
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']; AID = me['id']
code, ws = a.api('POST', '/workspaces', {'name': 'UI-Team'}, expect=200); wid = ws['id']
code, pr = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'UI-Team-Projekt'}, expect=200); pid = pr['id']
BOB = f'uiteam{int(time.time())}@example.test'
a.api('POST', '/invitations', {'email': BOB, 'workspace_id': wid}, expect=200)
inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob UI'}, allow_redirects=False)
bid = bob.api('GET', '/me')[1]['id']
mine = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Zum Ziehen', 'assignee_id': AID, 'estimate_minutes': 60}, expect=200)[1]['id']
free = [a.api('POST', f'/projects/{pid}/tasks', {'title': f'Frei {i}', 'estimate_minutes': 60}, expect=200)[1]['id'] for i in range(3)]
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1400, 'height': 850}).new_page()
    errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    pg.goto(BASE + f'/w/{wid}/team'); pg.wait_for_selector('.task-card', timeout=10000)
    ok(pg.locator('text=Nicht zugewiesen').first.is_visible() and pg.locator('text=Bob UI').first.is_visible(), 'Spalten für nicht zugewiesen und Mitglieder')
    # Ziehen: Karte «Zum Ziehen» auf die Spalte von Bob
    col_bob = pg.locator('section, div').filter(has=pg.locator('h3:has-text("Bob UI"), p:has-text("Bob UI"), span:has-text("Bob UI")')).last
    card = pg.locator('.task-card:has-text("Zum Ziehen")').first
    target = pg.locator('section.rounded-xl:has-text("Bob UI")').first
    card.drag_to(target); pg.wait_for_timeout(900)
    ok(a.api('GET', f'/tasks/{mine}')[1]['assignee_id'] == bid, 'Ziehen auf Bobs Spalte weist die Aufgabe Bob zu')
    # Vorschläge
    pg.click('button:has-text("Verteil-Vorschläge")'); pg.wait_for_selector('button:has-text("Ausgewählte zuweisen")', timeout=8000)
    ok(pg.locator('text=Frei 0').first.is_visible(), 'Vorschlagsdialog listet die offenen Aufgaben')
    pg.screenshot(path='/tmp/ui-team-sug.png')
    pg.click('button:has-text("Ausgewählte zuweisen")'); pg.wait_for_timeout(1200)
    got = [a.api('GET', f'/tasks/{t}')[1]['assignee_id'] for t in free]
    ok(all(g is not None for g in got), f'Übernehmen weist alle Vorschläge zu ({got})')
    ok(not errs, f'keine Konsolenfehler: {errs[:3]}')
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
