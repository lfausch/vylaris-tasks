#!/usr/bin/env python3
"""Oberfläche: Mail-Modus im Profil, Mitlesen-Schalter in den KI-Einstellungen, 390 px ohne Überlauf."""
import subprocess, sys, os, re, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql("update vt_users set prefs=json_remove(ifnull(prefs,'{}'),'$.email','$.email_mode') where email='admin@example.test'")
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
since = time.time() - 1
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    ctx = b.new_context(viewport={'width': 1360, 'height': 900}); pg = ctx.new_page()
    errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    pg.goto(BASE + '/settings?tab=profile'); pg.wait_for_selector('text=Wie sollen Mails kommen?')
    sel = pg.locator('select:has(option:has-text("Einmal täglich"))')
    ok(sel.input_value() == 'bundle', 'Profil: Standard ist «gesammelt»')
    ok(pg.locator('text=Nachts zwischen 21 und 7 Uhr kommen keine Mails').is_visible(), 'Profil: Hinweis zu Ruhezeit und Gelesenem sichtbar')
    sel.select_option('daily'); pg.click('button:has-text("Speichern")'); pg.wait_for_timeout(700)
    ok(sql("select json_unquote(json_extract(prefs,'$.email_mode')) from vt_users where email='admin@example.test'") == 'daily', 'Profil: Tagesmodus gespeichert')
    pg.reload(); pg.wait_for_selector('text=Wie sollen Mails kommen?'); ok(sel.input_value() == 'daily', 'Profil: Auswahl bleibt nach Neuladen')
    pg.locator('label:has-text("Benachrichtigungen per E-Mail erhalten") input').uncheck(); pg.wait_for_timeout(300)
    ok(not pg.locator('text=Wie sollen Mails kommen?').is_visible(), 'Profil: Modus-Auswahl verschwindet bei ausgeschalteten Mails')
    pg.locator('label:has-text("Benachrichtigungen per E-Mail erhalten") input').check(); sel.select_option('bundle'); pg.click('button:has-text("Speichern")'); pg.wait_for_timeout(700)
    pg.goto(BASE + '/settings?tab=ai'); pg.wait_for_timeout(800)
    cb = pg.locator('label:has-text("im Team-Chat mitlesen"), label:has-text("mitlesen")').first
    ok(cb.is_visible(), 'KI-Einstellungen: Schalter «Mitlesen» sichtbar')
    box = cb.locator('input'); was = box.is_checked(); box.click(); pg.locator('button[@click="saveAdmin(\'assistant\')"]').click(); pg.wait_for_timeout(800)
    ok(sql("select value from vt_settings where `key`='assistant_listen'") == ('0' if was else '1'), 'KI-Einstellungen: Schalter wird gespeichert')
    box.click(); pg.locator('button[@click="saveAdmin(\'assistant\')"]').click(); pg.wait_for_timeout(600)
    for tab in ('profile', 'ai'):
        m = b.new_context(viewport={'width': 390, 'height': 800}, storage_state=ctx.storage_state()).new_page(); m.goto(BASE + f'/settings?tab={tab}'); m.wait_for_timeout(900)
        ok(m.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1'), f'390 px ohne Querüberlauf ({tab})')
    ok(not errs, 'Keine Konsolenfehler: ' + '; '.join(errs[:3]))
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
