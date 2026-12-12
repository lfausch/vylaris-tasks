#!/usr/bin/env python3
"""Oberfläche: Gedächtnis und Erinnerungen des Assistenten in den Einstellungen."""
import subprocess, sys, os, re, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql('delete from vt_assistant_memories'); sql('delete from vt_assistant_reminders')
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

    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    pg.goto(BASE + '/settings?tab=memory'); pg.wait_for_selector('text=Gedächtnis und Erinnerungen des Assistenten')
    ok(pg.locator('text=Noch nichts gespeichert').is_visible(), 'Leeres Gedächtnis zeigt einen Hinweis')
    pg.fill('input[placeholder="Neue Notiz"]', 'UI-Notiz: Freitags keine Meetings'); pg.click('button:has-text("Hinzufügen")'); pg.wait_for_selector('text=UI-Notiz: Freitags keine Meetings')
    ok(sql("select count(*) from vt_assistant_memories where body like 'UI-Notiz%'") == '1', 'Notiz wird gespeichert und angezeigt')
    pg.fill('.card:has-text("Erinnerungen und geplante Aufträge") input[maxlength="600"]', 'UI-Erinnerung')
    pg.fill('input[type=datetime-local]', (time.strftime('%Y-%m-%dT%H:%M', time.localtime(time.time() + 7200))))
    pg.select_option('.card:has-text("Erinnerungen und geplante Aufträge") select', 'weekdays')
    pg.click('button:has-text("Erinnerung anlegen")'); pg.wait_for_selector('text=UI-Erinnerung')
    ok(sql("select repeat_every from vt_assistant_reminders where text='UI-Erinnerung'") == 'weekdays' and pg.locator('text=werktags').count() >= 1, 'Erinnerung mit Wiederholung angelegt')
    pg.click('.card:has-text("UI-Notiz") button[aria-label="Löschen"] >> nth=0'); pg.locator('.modal[role=dialog] >> visible=true').first.wait_for(); pg.click('.modal[role=dialog] >> visible=true >> button:has-text("Löschen")'); pg.wait_for_timeout(500)
    ok(sql("select count(*) from vt_assistant_memories") == '0', 'Notiz lässt sich vergessen')
    pg.goto(BASE + '/assistant'); pg.wait_for_selector('button:has-text("Chat löschen")')
    pg.fill('textarea', 'Hallo Test'); pg.keyboard.press('Enter'); pg.wait_for_selector('text=Hallo Test')
    for _ in range(40):
        if sql("select count(*) from vt_ai_jobs where status in ('pending','running')") == '0': break
        time.sleep(0.5)
    pg.wait_for_timeout(1000)
    pg.click('button:has-text("Chat löschen")'); pg.locator('.modal[role=dialog] >> visible=true').first.wait_for(); pg.click('.modal[role=dialog] >> visible=true >> button:has-text("Löschen")'); pg.wait_for_timeout(800)
    ok(pg.locator('text=Hallo Test').count() == 0, 'Chat mit dem Assistenten lässt sich in der Oberfläche löschen')
    ok(not errs, 'keine Konsolenfehler: ' + str(errs))
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
