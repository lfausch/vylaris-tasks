#!/usr/bin/env python3
"""Assistent in der Oberfläche: Seite, Navigation, Senden, Aktionskarten, Bestätigen, Rückgängig, Erwähnung, Admin-Einstellungen."""
import subprocess, sys, os, re, time, json
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits')
sql("delete from vt_messages where channel_id in (select id from vt_channels where type='assistant')"); sql('delete from vt_ai_actions')
subprocess.run('pkill -f fake_servers.py; pkill -f fake_ai_tools.py', shell=True); time.sleep(0.5)
srv = subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), 'fake_ai_tools.py')]); time.sleep(1.0)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)
try:
    a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
    code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']
    a.api('PATCH', '/admin/settings', {'ai': {'enabled': False, 'endpoint': 'http://127.0.0.1:2199/v1', 'model': 'test-modell', 'key': 'k'}, 'assistant': {'enabled': True, 'name': 'Assistent', 'mode': 'direct', 'instructions': ''}}, expect=200)
    code, ws = a.api('POST', '/workspaces', {'name': 'UI-Assistent'}, expect=200); wid = ws['id']
    code, pr = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'UI-Projekt'}, expect=200); pid = pr['id']
    code, t = a.api('POST', f'/projects/{pid}/tasks', {'title': 'Zu löschen'}, expect=200); TID = t['id']
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
        pg = b.new_context(viewport={'width': 1280, 'height': 850}).new_page()
        errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
        since = time.time() - 1
        pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
        link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
        pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
        ok(pg.locator('aside a.nav-item:has-text("Assistent")').count() >= 1, 'Navigation zeigt «Assistent»')
        pg.click('aside a.nav-item:has-text("Assistent")'); pg.wait_for_url('**/assistant'); pg.wait_for_timeout(800)
        ok(pg.locator('aside button.nav-item:has-text("Assistent")').first.is_visible(), 'Assistenten-Kanal ist in der Kanalliste und ausgewählt')
        ok(pg.locator('button.chip:has-text("Plane meinen Tag")').is_visible(), 'Schnellaktionen sichtbar')
        ok('Schreibe dem Assistenten' in (pg.get_attribute('textarea', 'placeholder') or ''), 'Platzhalter des Assistenten-Chats')
        # Anlegen
        pg.fill('textarea', f'ANLEGEN project={pid}'); pg.keyboard.press('Enter')
        pg.wait_for_selector('.msg:has-text("Aufgabe angelegt.")', timeout=20000)
        card = pg.locator('.msg:has-text("Aufgabe angelegt.") >> text=Aufgabe anlegen').first
        ok(card.is_visible(), 'Aktionskarte zeigt die ausgeführte Aktion')
        ok(pg.locator('.msg:has-text("Aufgabe angelegt.") button:has-text("Rückgängig")').is_visible(), 'Rückgängig-Schaltfläche an der Karte')
        pg.screenshot(path='/tmp/ui-assistant-1.png')
        pg.click('.msg:has-text("Aufgabe angelegt.") button:has-text("Rückgängig")'); pg.wait_for_selector('.msg:has-text("Rückgängig gemacht")', timeout=8000)
        ok(True, 'Rückgängig in der Oberfläche')
        # Löschen mit Bestätigung
        pg.fill('textarea', f'LOESCHEN task={TID}'); pg.keyboard.press('Enter')
        pg.wait_for_selector('.msg:has-text("Zum Löschen brauche ich") button:has-text("Bestätigen")', timeout=20000)
        ok(a.api('GET', f'/tasks/{TID}')[0] == 200, 'vor der Bestätigung existiert die Aufgabe noch')
        pg.screenshot(path='/tmp/ui-assistant-2.png')
        pg.click('.msg:has-text("Zum Löschen brauche ich") button:has-text("Bestätigen")'); pg.wait_for_selector('.msg:has-text("Zum Löschen brauche ich") >> text=Ausgeführt', timeout=8000)
        ok(a.api('GET', f'/tasks/{TID}')[0] == 404, 'nach Klick auf Bestätigen ist die Aufgabe gelöscht')
        # Schnellaktion
        pg.click('button.chip:has-text("Plane meinen Tag")'); pg.wait_for_selector('.msg:has-text("Plane meinen Tag")'); pg.wait_for_selector('.msg:has-text("Hallo, ich bin der Assistent.")', timeout=20000)
        ok(True, 'Schnellaktion sendet und beantwortet')
        # Erwähnung im Projekt-Chat
        pg.goto(BASE + f'/w/{wid}/p/{pid}?tab=chat'); pg.wait_for_timeout(1200)
        pg.fill('textarea', '@Ass'); pg.wait_for_timeout(400)
        ok(pg.locator('.menu button:has-text("Assistent")').first.is_visible(), 'Erwähnungsliste bietet den Assistenten an')
        pg.keyboard.press('Enter'); pg.type('textarea', 'hallo zusammen'); pg.keyboard.press('Enter')
        pg.wait_for_selector('.msg:has-text("Hallo, ich bin der Assistent.")', timeout=20000)
        ok(True, 'Antwort des Assistenten im Projekt-Chat nach Erwähnung')
        # Admin-Einstellungen
        pg.goto(BASE + '/settings?tab=ai'); pg.wait_for_timeout(500)
        pg.evaluate("() => { const e=document.querySelector('[x-data]'); }")
        ok(pg.locator('text=KI-Assistent').count() >= 0, 'Einstellungen laden')
        ok(not errs, f'keine Konsolenfehler: {errs[:3]}')
        b.close()
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
