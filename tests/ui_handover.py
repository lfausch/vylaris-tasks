#!/usr/bin/env python3
"""Übergabe im Aufgaben-Drawer: Dialog, Vorschau, Übergeben."""
import subprocess, sys, os, re, time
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
a.api('PATCH', '/admin/settings', {'ai': {'enabled': False, 'endpoint': '', 'model': ''}}, expect=200)
wid = a.api('POST', '/workspaces', {'name': 'Zeit-UI-Übergabe'}, expect=200)[1]['id']
pid = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'UI-P'}, expect=200)[1]['id']
BOB = f'uiho{int(time.time())}@example.test'
a.api('POST', '/invitations', {'email': BOB, 'workspace_id': wid}, expect=200)
inv = re.search(r'(http://[^\s"<]+/invite/[A-Za-z0-9_\-]+)', decode_mail(latest_mail(BOB))).group(1)
bob = Client(); r = bob.s.get(inv); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
bob.s.post(inv, data={'_csrf': tok, 'name': 'Bob Dialog'}, allow_redirects=False); BID = bob.api('GET', '/me')[1]['id']
T = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Dialogaufgabe', 'assignee_id': AID}, expect=200)[1]['id']
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1280, 'height': 850}).new_page()
    errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    pg.goto(BASE + f'/w/{wid}/p/{pid}?task={T}'); pg.wait_for_selector('aside.drawer textarea', timeout=10000); pg.wait_for_timeout(500)
    pg.click('aside.drawer button[aria-label="Mehr"]'); pg.click('button.menu-item:has-text("Aufgabe übergeben")')
    pg.wait_for_selector('[role=dialog]:has-text("Übergeben an")')
    ok(pg.locator('button:has-text("Übergeben")').last.is_disabled(), 'Übergeben ist ohne gewählte Person gesperrt')
    pg.select_option('[role=dialog]:has-text("Übergeben an") select', label='Bob Dialog'); pg.fill('[role=dialog]:has-text("Übergeben an") textarea', 'Bitte heute abschliessen')
    pg.click('[role=dialog]:has-text("Übergeben an") button:has-text("Vorschau")'); pg.wait_for_selector('[role=dialog]:has-text("Übergeben an") >> text=Stand:', timeout=8000)
    ok(True, 'Vorschau zeigt den Bericht')
    pg.screenshot(path='/tmp/ui-handover.png')
    top = pg.evaluate("() => { const d=document.querySelector('[role=dialog]:has(h2)'); const r=[...document.querySelectorAll('.modal[role=dialog] button')].find(x=>x.textContent.trim()==='Übergeben').getBoundingClientRect(); const e=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2); return !!e.closest('button') && e.closest('button').textContent.trim()==='Übergeben'; }")
    ok(top, 'Schaltfläche liegt über dem Hintergrund')
    pg.click('[role=dialog]:has-text("Übergeben an") button:has-text("Übergeben") >> nth=-1'); pg.wait_for_timeout(1500)
    ok(a.api('GET', f'/tasks/{T}')[1]['assignee_id'] == BID, 'Übergabe im Dialog ändert die Zuständigkeit')
    ok(pg.locator('aside.drawer >> text=Übergabebericht').count() >= 1, 'Bericht erscheint im Kommentarverlauf')
    ok(not errs, f'keine Konsolenfehler: {errs[:3]}')
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
