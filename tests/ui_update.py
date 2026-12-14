#!/usr/bin/env python3
"""Update-Seite: Kanalauswahl (Stable/Beta) in der Oberfläche und über die API, Rechte, Audit."""
import subprocess, sys, os, re, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql("delete from vt_settings where `key`='update_channel'")
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
# API: Rechte und Validierung
a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']
code, d = a.api('GET', '/admin/update/check'); ok(code == 200 and d['channel'] == 'stable', 'API: Standardkanal stable')
code, d = a.api('POST', '/admin/update/channel', {'channel': 'canary'}); ok(code == 422, 'API: unbekannter Kanal wird abgelehnt (422)')
code, d = a.api('POST', '/admin/update/channel', {}); ok(code == 422, 'API: fehlender Kanal wird abgelehnt')
code, d = a.api('POST', '/admin/update/channel', {'channel': 'beta'}); ok(code == 200 and d['channel'] == 'beta', 'API: Kanal beta gesetzt')
ok(sql("select value from vt_settings where `key`='update_channel'") == 'beta', 'API: Kanal in den Einstellungen gespeichert')
ok(sql("select count(*) from vt_audit_log where action='update.channel'") != '0', 'API: Änderung im Audit-Log')
code, d = a.api('GET', '/admin/update/check'); ok(d['channel'] == 'beta', 'API: Check nutzt den gespeicherten Kanal')
a.api('POST', '/admin/update/channel', {'channel': 'stable'}, expect=200)
since = time.time() - 1
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1360, 'height': 900}).new_page()
    errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' and 'github' not in m.text.lower() else None); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    pg.goto(BASE + '/settings?tab=update'); pg.wait_for_selector('#upd-channel')
    sel = pg.locator('#upd-channel')
    ok(sel.input_value() == 'stable', 'Seite: Kanal stable vorausgewählt')
    ok(pg.locator('text=Es werden nur geprüfte, reguläre Versionen angeboten').is_visible(), 'Seite: Hinweis zu Stable sichtbar')
    sel.select_option('beta'); pg.wait_for_selector('text=Vorabversionen zum Testen angeboten')
    ok(sql("select value from vt_settings where `key`='update_channel'") == 'beta', 'Seite: Wechsel auf Beta wird gespeichert')
    ok(pg.locator('text=Vor jedem Update wird gesichert').is_visible(), 'Seite: Beta-Hinweis mit Sicherung sichtbar')
    pg.reload(); pg.wait_for_selector('#upd-channel')
    ok(pg.locator('#upd-channel').input_value() == 'beta', 'Seite: Auswahl bleibt nach Neuladen erhalten')
    pg.locator('#upd-channel').select_option('stable'); pg.wait_for_selector('text=Es werden nur geprüfte')
    ok(sql("select value from vt_settings where `key`='update_channel'") == 'stable', 'Seite: Zurück auf Stable')
    # Layout: kein Überlauf bei schmaler Breite
    pg.set_viewport_size({'width': 390, 'height': 800}); time.sleep(0.4)
    ok(pg.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'Seite: kein horizontaler Überlauf bei 390 px')
    ok(not errs, 'Keine Konsolenfehler ' + str(errs[:2]))
    b.close()
# Ohne Anmeldung: kein Zugriff
anon = Client(); code, d = anon.api('POST', '/admin/update/channel', {'channel': 'beta'}); ok(code in (401, 403), 'Ohne Anmeldung kein Zugriff auf den Kanalwechsel')
ok(sql("select value from vt_settings where `key`='update_channel'") == 'stable', 'Kanal blieb unverändert')
print(f'\nALLE {n} CHECKS BESTANDEN')
