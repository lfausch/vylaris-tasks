#!/usr/bin/env python3
"""UI-System: Kontrast-Token, Hinweise (Toasts), Verbindungsstatus, Ladebalken, Beschriftungen, Dialogfokus, schmale Seitenleiste, Reduced Motion."""
import subprocess, sys, os, re, time, json
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
def php(expr):
    code = f"define('APP_ROOT','{ROOT}'); require APP_ROOT.'/app/bootstrap.php'; echo json_encode({expr});"
    return json.loads(subprocess.run(['php', '-r', code], capture_output=True, text=True, cwd=ROOT).stdout)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)

# --- Kontrast-Token (reine Funktion)
def ratio(a, b):
    def L(c):
        f = lambda v: v/255/12.92 if v/255 <= 0.03928 else ((v/255+0.055)/1.055)**2.4
        return 0.2126*f(c[0])+0.7152*f(c[1])+0.0722*f(c[2])
    l1, l2 = L(a), L(b); return (max(l1, l2)+0.05)/(min(l1, l2)+0.05)
for c in ([99, 102, 241], [250, 204, 21], [16, 185, 129], [255, 255, 255], [0, 0, 0]):
    r = php(f"\\VT\\Core\\Branding::ensureContrast([{c[0]},{c[1]},{c[2]}],[255,255,255],4.7)")
    ok(ratio(r, [255, 255, 255]) >= 4.5, f'Primärfarbe {c} wird für weisse Schrift auf >= 4,5:1 gebracht ({ratio(r,[255,255,255]):.2f})')
dk = php("\\VT\\Core\\Branding::ensureContrast([30,30,60],[11,15,25],4.7)")
ok(ratio(dk, [11, 15, 25]) >= 4.5, 'Dunkle Primärfarbe wird auf dunklem Grund aufgehellt')

since = time.time() - 1
try:
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
        ctx = b.new_context(viewport={'width': 1360, 'height': 900}); pg = ctx.new_page()
        errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
        link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
        pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
        pg.wait_for_timeout(600)

        # --- Hinweise
        pg.evaluate("window.__hit = 0; VT.toast('Gelöscht', 'ok', {action: {label: 'Rückgängig', fn: () => { window.__hit++; }}})")
        pg.wait_for_selector('.toast button:has-text("Rückgängig")')
        pg.click('.toast button:has-text("Rückgängig")')
        ok(pg.evaluate('window.__hit') == 1 and pg.locator('.toast').count() == 0, 'Hinweis mit Aktion: Klick führt aus und schliesst den Hinweis')
        pg.evaluate("VT.toast('Kaputt', 'error')")
        ok(pg.locator('.toast[role=alert]:has-text("Kaputt")').count() == 1, 'Fehlerhinweise sind role=alert')
        pg.evaluate("VT.toast('Info', 'info'); VT.toast('Info', 'info')")
        ok(pg.locator('.toast:has-text("Info")').count() == 1, 'Gleiche Meldung wird nicht doppelt gestapelt')
        pg.evaluate("for (let i=0;i<8;i++) VT.toast('Nr '+i, 'ok')")
        ok(pg.locator('.toast').count() <= 4, 'Höchstens vier Hinweise gleichzeitig')
        pg.evaluate("Alpine.store('ui').toasts.splice(0)")
        pg.evaluate("window.__id = VT.toast('Lädt …', 'loading')"); pg.wait_for_timeout(5000)
        ok(pg.locator('.toast:has-text("Lädt")').count() == 1, 'Lade-Hinweis bleibt bis zum Schliessen')
        pg.evaluate("VT.toastClose(window.__id)"); ok(pg.locator('.toast').count() == 0, 'Lade-Hinweis lässt sich programmatisch schliessen')

        # --- statusspezifische Fehlertexte
        pg.route('**/api/v1/ux-test403', lambda r: r.fulfill(status=403, content_type='application/json', body='{"ok":false}'))
        msg = pg.evaluate("VT.get('/ux-test403', {silent: true}).then(() => '', e => e.message)")
        ok('Berechtigung' in msg, 'HTTP 403 ohne Servertext: verständliche Meldung')
        pg.route('**/api/v1/ux-test500', lambda r: r.fulfill(status=500, content_type='text/html', body='boom'))
        msg = pg.evaluate("VT.get('/ux-test500', {silent: true}).then(() => '', e => e.message)")
        ok('Server' in msg, 'HTTP 5xx ohne Servertext: verständliche Meldung')

        # --- Ladebalken (nur bei echten, länger laufenden Anfragen)
        held = []
        pg.route('**/api/v1/ux-slow', lambda r: held.append(r))
        pg.evaluate("() => { window.__p = VT.get('/ux-slow').catch(() => 1); }")
        pg.wait_for_timeout(150); ok(not pg.locator('#vt-topbar.on').count(), 'Ladebalken erscheint nicht sofort (kein Flackern)')
        pg.wait_for_timeout(500); ok(pg.locator('#vt-topbar.on').count() == 1, 'Ladebalken erscheint bei längerer Anfrage')
        held[0].fulfill(status=200, content_type='application/json', body='{"ok":true,"data":{}}'); pg.wait_for_timeout(500)
        ok(pg.locator('#vt-topbar.on').count() == 0, 'Ladebalken verschwindet nach Abschluss')
        pg.route('**/api/v1/notifications/count', lambda r: r.continue_())

        # --- Verbindungsstatus
        ok(not pg.locator('[role=alert]:has-text("Keine Verbindung")').is_visible(), 'Offline-Banner ist zunächst verborgen')
        ctx.set_offline(True)
        pg.evaluate("() => { VT.get('/notifications/count', {silent: true}).catch(() => 0); }")
        pg.wait_for_selector('[role=alert]:has-text("Keine Verbindung zum Server")', timeout=4000)
        ok(True, 'Netzwerkfehler zeigt das Offline-Banner')
        ctx.set_offline(False)
        ok(pg.locator('button:has-text("Jetzt erneut versuchen")').count() == 1, 'Banner bietet «Jetzt erneut versuchen» an')
        pg.wait_for_function("() => !Alpine.store('net').offline", timeout=12000)
        ok(pg.locator('[role=alert]:has-text("Keine Verbindung")').is_visible() is False and pg.locator('.toast:has-text("Verbindung wiederhergestellt")').count() == 1, 'Automatische Wiederverbindung: Banner verschwindet, ein Hinweis bestätigt es')
        pg.evaluate("Alpine.store('ui').toasts.splice(0)")

        # --- Beschriftungen
        pg.goto(BASE + '/settings?tab=profile'); pg.wait_for_selector('label.label'); pg.wait_for_timeout(600)
        bad = pg.evaluate("[...document.querySelectorAll('label.label')].filter(l => !l.htmlFor || !document.getElementById(l.htmlFor)).length")
        ok(bad == 0, 'Alle Feldbeschriftungen sind mit ihrem Feld verbunden')
        unnamed = pg.evaluate("[...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),select,textarea')].filter(f => f.offsetParent && !f.labels.length && !f.getAttribute('aria-label')).length")
        ok(unnamed == 0, 'Kein sichtbares Feld ohne Namen')

        # --- Dialogfokus
        pg.goto(BASE + '/settings?tab=profile'); pg.wait_for_selector('label.label')
        pg.evaluate("document.querySelector('main#main').focus()")
        pg.evaluate("() => { window.__c = VT.confirm('Wirklich?', {danger: true}); }")
        pg.wait_for_selector('[role=dialog]:visible, [role=alertdialog]:visible'); pg.wait_for_timeout(300)
        inside = lambda: pg.evaluate("(() => { const d = [...document.querySelectorAll('[role=dialog],[role=alertdialog]')].filter(e => e.getClientRects().length).pop(); return !!d && d.contains(document.activeElement); })()")
        ok(inside(), 'Beim Öffnen wandert der Fokus in den Dialog')
        for _ in range(8): pg.keyboard.press('Tab')
        ok(inside(), 'Tab bleibt im Dialog gefangen')
        pg.keyboard.press('Shift+Tab'); ok(inside(), 'Shift+Tab bleibt im Dialog gefangen')
        pg.keyboard.press('Escape'); pg.wait_for_timeout(400)
        ok(pg.locator('[role=dialog]:visible, [role=alertdialog]:visible').count() == 0, 'Esc schliesst den Dialog')

        # --- Schaltfläche im Ladezustand
        pg.evaluate("document.body.insertAdjacentHTML('beforeend','<button id=bz class=\"btn btn-primary\" aria-busy=true><i class=\"bx bx-save\"></i>Speichern</button>')")
        ok(pg.evaluate("getComputedStyle(document.getElementById('bz'),'::before').content") != 'none' and pg.evaluate("getComputedStyle(document.querySelector('#bz > i')).display") == 'none' and pg.evaluate("getComputedStyle(document.getElementById('bz')).pointerEvents") == 'none', 'aria-busy zeigt einen Spinner statt des Icons und sperrt die Schaltfläche')
        pg.evaluate("document.getElementById('bz').remove()")

        # --- Schmale Seitenleiste
        pg.goto(BASE + '/'); pg.wait_for_selector('[data-side-toggle]'); pg.wait_for_timeout(500)
        w0 = pg.evaluate("document.querySelector('aside[data-side]').getBoundingClientRect().width")
        pg.click('[data-side-toggle]'); pg.wait_for_timeout(500)
        w1 = pg.evaluate("document.querySelector('aside[data-side]').getBoundingClientRect().width")
        ok(w0 > 240 and w1 < 90, f'Seitenleiste lässt sich verkleinern ({w0:.0f} → {w1:.0f} px)')
        ok(pg.evaluate("document.querySelector('[data-side-toggle]').getAttribute('aria-pressed')") == 'true' and pg.evaluate("[...document.querySelectorAll('aside .nav-item')].every(a => a.title)"), 'Zustand ist per aria-pressed ausgewiesen, Einträge haben einen Tooltip')
        pg.reload(); pg.wait_for_selector('[data-side-toggle]'); pg.wait_for_timeout(500)
        ok(pg.evaluate("document.querySelector('aside[data-side]').getBoundingClientRect().width") < 90, 'Wahl bleibt nach dem Neuladen erhalten')
        pg.click('[data-side-toggle]'); pg.wait_for_timeout(500)
        ok(pg.evaluate("document.querySelector('aside[data-side]').getBoundingClientRect().width") > 240, 'Wieder erweiterbar')

        # --- Reduced Motion
        ctx2 = b.new_context(viewport={'width': 1360, 'height': 900}, reduced_motion='reduce'); pg2 = ctx2.new_page()
        pg2.goto(BASE + '/login')
        ok(pg2.evaluate("getComputedStyle(document.documentElement).getPropertyValue('--dur-base').trim()") == '.01ms', 'Reduzierte Bewegung setzt die Bewegungs-Token auf nahezu null')
        ctx2.close()

        # --- Mobil: Seitenleiste bleibt Schublade, kein Mini-Zustand
        ctxm = b.new_context(viewport={'width': 390, 'height': 800}); pm = ctxm.new_page(); pm.goto(BASE + '/login')
        ok(pm.evaluate("document.documentElement.scrollWidth <= 391"), 'Login mobil ohne horizontalen Überlauf')
        ok(not errs, 'Keine JavaScript-Fehler: ' + '; '.join(errs))
        b.close()
finally:
    pass
print(f'\n{n} Prüfungen bestanden')
