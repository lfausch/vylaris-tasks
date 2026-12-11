#!/usr/bin/env python3
"""Dialoge (Bestätigen, Eingabe, Drawer, Palette) liegen über dem Hintergrund und sind klickbar."""
import subprocess, sys, os, re, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'])
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg = b.new_context(viewport={'width': 1280, 'height': 800}).new_page()
    since = time.time() - 1
    pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
    pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
    # Bestätigungsdialog: Schaltfläche muss das oberste Element sein und die Antwort liefern
    pg.evaluate("() => { window.__r = null; VT.confirm('Update starten?', 'Test', 'Update starten', false).then(v => window.__r = v); }")
    pg.wait_for_selector('[role=dialog] button:has-text("Update starten"):visible'); pg.wait_for_timeout(400)
    top = pg.evaluate("""() => { const b=[...document.querySelectorAll('[role=dialog] button')].find(x=>x.textContent.includes('Update starten')); const r=b.getBoundingClientRect(); const e=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2); return b===e||b.contains(e); }""")
    ok(top, 'Bestätigen-Schaltfläche liegt über dem Hintergrund')
    ok(pg.evaluate("() => { const f=[...document.querySelectorAll('[role=dialog]')].find(x=>x.offsetWidth>0); const r=f.getBoundingClientRect(); const e=document.elementFromPoint(r.x+20,r.y+20); return f.contains(e); }"), 'Dialogtext wird nicht überdeckt (kein Weichzeichner)')
    pg.click('[role=dialog] button:has-text("Update starten")'); pg.wait_for_timeout(200)
    ok(pg.evaluate('() => window.__r') is True, 'Klick auf Bestätigen liefert true')
    pg.evaluate("() => { window.__r = null; VT.confirm('Löschen?', null, 'Löschen').then(v => window.__r = v); }"); pg.wait_for_timeout(300)
    pg.click('[role=dialog] button:has-text("Abbrechen")'); pg.wait_for_timeout(200)
    ok(pg.evaluate('() => window.__r') is False, 'Abbrechen liefert false')
    # Palette, Hilfe
    pg.keyboard.press('Control+k'); pg.wait_for_timeout(400)
    ok(pg.evaluate("() => { const i=document.querySelector('[role=dialog] input, input[placeholder*=Suche]'); if(!i) return false; const r=i.getBoundingClientRect(); const e=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2); return i===e; }"), 'Palette liegt über dem Hintergrund')
    pg.keyboard.press('Escape')
    # Update-Dialog in den Einstellungen (falls erreichbar): Seite lädt ohne Fehler
    pg.goto(BASE + '/settings'); pg.wait_for_timeout(600)
    ok(pg.locator('body').inner_text() != '', 'Einstellungen laden')
    # Alle weiteren Popups: oberstes Element im Dialog muss ein Dialog-Element sein
    TOP = """() => { const d=[...document.querySelectorAll('[role=dialog]')].filter(x=>x.offsetWidth>0).pop(); if(!d) return 'kein Dialog'; const pts=[[.5,.5],[.5,.15],[.9,.9]]; for (const [fx,fy] of pts){ const r=d.getBoundingClientRect(); const e=document.elementFromPoint(r.x+r.width*fx,r.y+r.height*fy); if(!d.contains(e)) return 'verdeckt bei '+fx+','+fy; } return 'ok'; }"""
    def check(name):
        pg.wait_for_timeout(450); r = pg.evaluate(TOP); ok(r == 'ok', f'{name}: nicht verdeckt ({r})')
    pg.goto(BASE + '/'); pg.wait_for_selector('text=Dashboard'); pg.wait_for_timeout(500)
    pg.evaluate("() => document.dispatchEvent(new KeyboardEvent('keydown',{key:'?',bubbles:true}))"); check('Tastenkürzel'); pg.keyboard.press('Escape')
    wid = pg.evaluate('() => VT.boot.workspaces[0].id')
    pg.goto(f'{BASE}/w/{wid}'); pg.wait_for_timeout(600)
    pg.locator('button:has-text("Neues Projekt")').first.click(); check('Neues Projekt'); pg.keyboard.press('Escape')
    pid = pg.evaluate(f"() => VT.get('/workspaces/{wid}/projects').then(l=>l[0].id)")
    pg.goto(f'{BASE}/w/{wid}/p/{pid}'); pg.wait_for_selector('.task-row'); pg.locator('.task-row .task-title, .task-row').first.click(); check('Aufgaben-Drawer'); pg.keyboard.press('Escape')
    pg.goto(BASE + '/inbox'); pg.wait_for_timeout(600)
    pg.evaluate("() => { const el=[...document.querySelectorAll('button')].find(b=>b.getAttribute('@click')==='edit(null)'); const d=Alpine.$data(el); d.tab='accounts'; d.edit(null); }"); check('Postfach-Formular'); pg.keyboard.press('Escape')
    b.close()
print(f'\nALLE {n} CHECKS BESTANDEN')
