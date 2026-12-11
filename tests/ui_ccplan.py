#!/usr/bin/env python3
"""Oberfläche: Persona-Einstellungen, Postfach im CC-Modus anlegen, CC-Protokoll."""
import subprocess, sys, os, re, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql('delete from vt_mail_accounts')
sql("delete from vt_settings where `key` in ('assistant_name','assistant_gender','ai_endpoint','ai_model')"); sql("insert into vt_settings (`key`,value) values ('ai_endpoint','http://127.0.0.1:2199/v1'),('ai_model','test-modell')")
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1360, 'height': 900}).new_page()
    errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    ok(pg.locator('nav a:has-text("Andrea")').count() == 1, 'Menüeintrag trägt den Namen der Persona (Andrea)')
    pg.goto(BASE + '/settings?tab=ai'); pg.wait_for_selector('text=Geschlecht der Persona')
    ok(pg.input_value('input[placeholder="Andrea"]') == 'Andrea' and pg.locator('select:has(option:has-text("Männlich"))').first.input_value() == 'm', 'Einstellungen zeigen Andrea und «männlich» als Standard')
    pg.fill('input[placeholder="Andrea"]', 'Robin'); pg.select_option('select:has(option:has-text("Männlich"))', 'f')
    btn = pg.locator('section:has-text("Geschlecht der Persona") button.btn-primary:has-text("Speichern")').last; btn.click(); pg.wait_for_timeout(1000)
    ok(sql("select value from vt_settings where `key`='assistant_name'") == 'Robin' and sql("select value from vt_settings where `key`='assistant_gender'") == 'f', 'Persona wird gespeichert')
    pg.reload(); pg.wait_for_selector('nav a:has-text("Robin")'); ok(True, 'Menüeintrag zeigt den neuen Namen')
    # zurück auf Standard
    pg.goto(BASE + '/settings?tab=ai'); pg.wait_for_selector('text=Geschlecht der Persona'); pg.fill('input[placeholder="Andrea"]', 'Andrea'); pg.select_option('select:has(option:has-text("Männlich"))', 'm')
    pg.locator('section:has-text("Geschlecht der Persona") button.btn-primary:has-text("Speichern")').last.click(); pg.wait_for_timeout(1000)
    # Postfach
    pg.goto(BASE + '/inbox'); pg.click('button.tab:has-text("Postfächer")'); pg.click('button:has-text("Postfach hinzufügen")'); pg.wait_for_selector('.modal:has-text("Modus")')
    ok(pg.locator('.modal input[type=email]').count() == 1 and not pg.locator('.modal input[type=email]').is_visible(), 'Adressfeld erscheint nur im CC-Modus')
    pg.select_option('.modal select:has(option:has-text("CC-Planung"))', 'cc'); pg.wait_for_timeout(300); ok(pg.locator('.modal input[type=email]').is_visible(), 'CC-Modus zeigt Adresse und Standardprojekt')
    pg.fill('.modal input[placeholder="Support-Postfach"]', 'UI-CC'); pg.fill('.modal input[placeholder="imap.example.com"]', '127.0.0.1'); pg.fill('.modal input[autocomplete=off]', 'plan@ui.example'); pg.fill('.modal input[type=password]', 'x')
    pg.fill('.modal input[type=email]', 'plan@ui.example'); pg.screenshot(path='/tmp/ui-ccplan.png')
    pg.click('.modal button.btn-primary:has-text("Speichern")'); pg.wait_for_timeout(1000)
    ok(sql("select mode from vt_mail_accounts where name='UI-CC'") == 'cc', 'Postfach im CC-Modus gespeichert')
    ok(pg.locator('.badge:has-text("CC-Planung")').count() >= 1, 'Kontoliste kennzeichnet den CC-Modus')
    pg.click('button.tab:has-text("CC-Planung")'); pg.wait_for_selector('text=Setze dieses Postfach')
    ok(True, 'CC-Protokoll lässt sich öffnen')
    sql("delete from vt_mail_accounts where name='UI-CC'")
    ok(not errs, f'keine Konsolenfehler: {errs[:3]}')
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
