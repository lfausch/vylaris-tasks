#!/usr/bin/env python3
"""Bedienungs-Test im Browser: Aufgabe anlegen, abhaken, verschieben (Drag & Drop), Drawer bearbeiten, Chat, Palette, Dunkelmodus."""
import subprocess
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','update vt_users set prefs=\'{"theme":"light"}\' where email=\'admin@example.test\'; delete from vt_rate_limits'])  # reset_theme
import sys, os, re, time, subprocess
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'])
errors = []; n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1440, 'height': 900}).new_page()
    pg.on('console', lambda m: errors.append(m.text) if (m.type == 'error' or 'Alpine' in m.text) else None)
    pg.on('pageerror', lambda e: errors.append(str(e)))
    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dein Postfach')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    wid = pg.evaluate('() => VT.boot.workspaces[0].id')
    pid = pg.evaluate(f"() => VT.post('/workspaces/{wid}/projects', {{name:'Flow-Test'}}).then(p=>p.id)")
    pg.goto(f'{BASE}/w/{wid}/p/{pid}'); pg.wait_for_selector('input[placeholder^="Neue Aufgabe"]')
    inp = pg.locator('input[placeholder^="Neue Aufgabe"]').first
    for t in ['Erste', 'Zweite', 'Dritte']:
        inp.fill(t); inp.press('Enter'); pg.wait_for_selector(f'.task-row:has-text("{t}")')
    ok(pg.locator('.task-row').count() == 3, 'drei Aufgaben per Enter angelegt')
    titles = lambda: [x.strip() for x in pg.locator('.task-row button.truncate').all_inner_texts()]
    ok(titles() == ['Erste', 'Zweite', 'Dritte'], f'Reihenfolge {titles()}')
    # Drag & Drop: Dritte vor Erste
    src = pg.locator('.task-row:has-text("Dritte")'); dst = pg.locator('.task-row:has-text("Erste")')
    sb, db = src.bounding_box(), dst.bounding_box()
    pg.mouse.move(sb['x'] + 60, sb['y'] + sb['height'] / 2); pg.mouse.down(); pg.mouse.move(db['x'] + 80, db['y'] + 4, steps=12); pg.mouse.up(); pg.wait_for_timeout(900)
    ok(titles()[0] == 'Dritte', f'Drag & Drop sortiert um: {titles()}')
    pg.reload(); pg.wait_for_selector('.task-row'); ok(titles()[0] == 'Dritte', 'Reihenfolge bleibt nach Neuladen erhalten')
    # Abhaken
    pg.locator('.task-row:has-text("Zweite") input.check-round').first.check(); pg.wait_for_timeout(700)
    done = subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-N','-e',f"select s.kind from vt_tasks t join vt_statuses s on s.id=t.status_id where t.project_id={pid} and t.title='Zweite'"], capture_output=True, text=True).stdout.strip(); ok(done == 'done', 'Abhaken setzt Status «erledigt»')
    # Drawer
    pg.locator('.task-row button.truncate:has-text("Erste")').click(); pg.wait_for_selector('aside.drawer'); 
    pg.fill('aside.drawer textarea', 'Erste (bearbeitet)'); pg.keyboard.press('Tab'); pg.wait_for_timeout(800)
    sub = pg.locator('aside.drawer input[placeholder^="Unteraufgabe"]'); sub.fill('Teilschritt'); sub.press('Enter'); pg.wait_for_selector('aside.drawer >> text=Teilschritt')
    ok(True, 'Titel bearbeitet, Unteraufgabe hinzugefügt')
    pg.keyboard.press('Escape'); pg.wait_for_timeout(500)
    ok('Erste (bearbeitet)' in titles(), 'Titeländerung in der Liste sichtbar')
    # Palette
    pg.keyboard.press('Control+k'); pg.wait_for_selector('input[placeholder^="Suchen oder Befehl"]'); pg.keyboard.type('Flow'); pg.wait_for_timeout(700)
    ok(pg.locator('text=Flow-Test').count() >= 1, 'Befehlspalette findet das Projekt'); pg.keyboard.press('Escape')
    # Dunkelmodus
    before = pg.evaluate("() => document.documentElement.classList.contains('dark')")
    pg.locator('aside >> text=admin@example.test').first.click(); pg.locator('[role=menuitem]:has-text("Dunkles Design")').click(); pg.wait_for_timeout(400)
    ok(pg.evaluate("() => document.documentElement.classList.contains('dark')") != before, 'Dunkelmodus umschaltbar'); pg.screenshot(path='/tmp/vt-shots/dark.png')
    # Chat im Projekt
    pg.goto(f'{BASE}/w/{wid}/p/{pid}?tab=chat'); pg.wait_for_selector('textarea[placeholder^="Nachricht"], [contenteditable][data-placeholder^="Nachricht"]', timeout=8000)
    box = pg.locator('textarea[placeholder^="Nachricht"]').first; box.fill('Hallo Team'); box.press('Enter'); pg.wait_for_selector('text=Hallo Team'); ok(True, 'Chat-Nachricht gesendet und angezeigt')
    pg.screenshot(path='/tmp/vt-shots/chat_flow.png')
    b.close()
real = [e for e in errors if 'favicon' not in e]
for e in real: print('KONSOLE:', e)
ok(not real, 'keine Konsolenfehler')
print(f'\nALLE {n} CHECKS BESTANDEN')
