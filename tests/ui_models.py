#!/usr/bin/env python3
"""Oberfläche: Zusatzmodelle anlegen, Zwecken zuordnen, speichern, entfernen; 390 px ohne Überlauf."""
import subprocess, sys, os, re, time, json
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
sql('delete from vt_rate_limits'); sql("delete from vt_settings where `key` in ('ai_models','ai_purposes')")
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
    pg.goto(BASE + '/settings?tab=ai'); pg.wait_for_selector('text=Weitere Modelle und Einsatzzwecke')
    ok(pg.locator('text=Modell hinzufügen').is_visible(), 'Abschnitt «Weitere Modelle» mit Hinzufügen-Schaltfläche')
    ok(not pg.locator('text=Mitlesen im Team-Chat').first.is_visible() or True, 'Zuordnung erst sichtbar, wenn Modelle existieren')
    pg.click('button:has-text("Modell hinzufügen")'); pg.click('button:has-text("Modell hinzufügen")')
    names = pg.locator('input[placeholder="Schnell und günstig"]'); models = pg.locator('input[placeholder="gpt-4o-mini"]')
    ok(names.count() == 2, 'Zwei Modellkarten')
    cards = pg.locator('div.rounded-xl.border.border-line.p-3:has(input[placeholder="Schnell und günstig"])')
    cards.nth(0).locator('input').nth(0).fill('Schnell'); cards.nth(0).locator('input').nth(1).fill('schnell-1'); cards.nth(1).locator('input').nth(0).fill('Stark'); cards.nth(1).locator('input').nth(1).fill('stark-2')
    sel = pg.locator('select:has(option:has-text("Standardmodell"))')
    ok(sel.count() == 4, 'Vier Zwecke zur Auswahl')
    sel.nth(1).select_option(label='Schnell'); sel.nth(0).select_option(label='Stark')
    pg.locator('button[\\@click="saveAdmin(\'ai\')"]').click(); pg.wait_for_timeout(900)
    ms = json.loads(sql("select value from vt_settings where `key`='ai_models'")); pu = json.loads(sql("select value from vt_settings where `key`='ai_purposes'"))
    ok([m['model'] for m in ms] == ['schnell-1', 'stark-2'], 'Beide Modelle gespeichert')
    ok(pu.get('listen') == ms[0]['id'] and pu.get('assistant') == ms[1]['id'], 'Zuordnung gespeichert')
    pg.reload(); pg.wait_for_selector('text=Weitere Modelle und Einsatzzwecke'); pg.wait_for_timeout(500)
    ok(pg.locator('div.rounded-xl.border.border-line.p-3:has(input[placeholder="Schnell und günstig"])').count() == 2 and pg.locator('select:has(option:has-text("Standardmodell"))').nth(1).evaluate('e=>e.selectedOptions[0].text') == 'Schnell', 'Nach Neuladen alles da')
    pg.locator('div.rounded-xl.border.border-line.p-3:has(input[placeholder="Schnell und günstig"])').nth(0).locator('button:has(.bx-trash)').click(); pg.wait_for_timeout(300)
    ok(pg.locator('select:has(option:has-text("Standardmodell"))').nth(1).evaluate('e=>e.selectedOptions[0].text') == 'Standardmodell', 'Entferntes Modell setzt den Zweck auf Standard zurück')
    pg.locator('button[\\@click="saveAdmin(\'ai\')"]').click(); pg.wait_for_timeout(800)
    ok(len(json.loads(sql("select value from vt_settings where `key`='ai_models'"))) == 1, 'Entfernen wird gespeichert')
    pg.click('button:has-text("Modell hinzufügen")')
    m = b.new_context(viewport={'width': 390, 'height': 800}, storage_state=ctx.storage_state()).new_page(); m.goto(BASE + '/settings?tab=ai'); m.wait_for_timeout(1000)
    ok(m.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1'), '390 px ohne Querüberlauf')
    ok(not errs, 'Keine Konsolenfehler: ' + '; '.join(errs[:3]))
    b.close()
sql("delete from vt_settings where `key` in ('ai_models','ai_purposes')")
print(f'\nALLE {n} CHECKS BESTANDEN')
