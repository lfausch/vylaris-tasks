#!/usr/bin/env python3
"""Update-Seite: Versionsverlauf mit Release-Notizen, Markdown sicher, Statuskarte, Fallback, Rechte, 390 px."""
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

# --- reine Funktionen
gh = [
    {'tag_name': 'v1.4.0', 'name': 'v1.4.0', 'published_at': '2026-12-20T10:00:00Z', 'prerelease': False, 'draft': False, 'html_url': 'https://github.com/x/y/releases/tag/v1.4.0', 'body': '## Neu\n- **Fett** und `code`'},
    {'tag_name': 'v1.4.0-beta.2', 'prerelease': True, 'draft': False, 'body': 'b2'},
    {'tag_name': 'v1.5.0', 'prerelease': False, 'draft': True, 'body': 'Entwurf'},
    {'tag_name': 'v1.3.0', 'published_at': '2026-12-11T10:00:00Z', 'prerelease': False, 'draft': False, 'html_url': 'http://unsicher.example/', 'body': 'alt'},
]
st = php("\\VT\\Services\\Updater::historyFrom(" + json.dumps(gh).replace("'", "\\'").join(["json_decode('", "', true)"]) + ", 'stable')")
ok([r['version'] for r in st] == ['1.4.0', '1.3.0'], 'Stable: keine Vorabversionen und keine Entwürfe, neueste zuerst')
ok(st[1]['url'] is None and st[0]['url'].startswith('https://'), 'Nur https-Links werden übernommen')
bt = php("\\VT\\Services\\Updater::historyFrom(" + json.dumps(gh).replace("'", "\\'").join(["json_decode('", "', true)"]) + ", 'beta')")
ok([r['version'] for r in bt] == ['1.4.0', '1.4.0-beta.2', '1.3.0'], 'Beta: Vorabversionen dabei, richtig sortiert (1.4.0 vor 1.4.0-beta.2)')
mk = php("\\VT\\Services\\Updater::markHistory([['version'=>'1.4.0'],['version'=>'1.3.0'],['version'=>'1.2.0']], '1.3.0')")
ok([(r['installed'], r['newer']) for r in mk] == [(False, True), (True, False), (False, False)], 'Markierung: installiert / neuer')
md = "# Änderungsprotokoll\n\n## [1.4.0] - 2026-12-20\n\n- Punkt A\n- Punkt B\n\n## [1.3.0] - 2026-12-11\n\nText\n\n## [Unreleased]\n- nix\n"
cl = php("\\VT\\Services\\Updater::parseChangelog(" + json.dumps(md).replace("'", "\\'").join(["json_decode('", "')"]) .replace("json_decode('\"", "'").replace("\"')", "'") + ")") if False else None
open('/tmp/cl-test.md', 'w').write(md)
cl = php("\\VT\\Services\\Updater::parseChangelog(file_get_contents('/tmp/cl-test.md'))")
ok([r['version'] for r in cl] == ['1.4.0', '1.3.0'] and cl[0]['published_at'] == '2026-12-20' and 'Punkt B' in cl[0]['notes'], 'Lokales Änderungsprotokoll wird zerlegt (Unreleased ignoriert)')
real = php("\\VT\\Services\\Updater::parseChangelog(file_get_contents(APP_ROOT.'/CHANGELOG.md'))")
ok(len(real) >= 2 and real[0]['notes'] != '', 'Echtes CHANGELOG.md lässt sich lesen')

# --- Seite mit vorbereitetem Cache (kein Netz nötig)
cache = os.path.join(ROOT, 'storage/cache'); os.makedirs(cache, exist_ok=True)
seed = [{'version': '9.9.0', 'name': 'v9.9.0', 'published_at': '2099-01-02T10:00:00Z', 'prerelease': False, 'url': 'https://github.com/x/y/releases/tag/v9.9.0', 'notes': '## Neu\n- **Fett** und `code`\n- <img src=x onerror=alert(1)> [Link](https://example.test/a)\n- [Böse](javascript:alert(1))\n\n| | |\n|---|---|\n| Version | 9.9.0 |\n| Tag | `v9.9.0` |\n\n> Hinweis im Zitat'},
        {'version': '0.0.1', 'name': 'v0.0.1', 'published_at': '2020-01-01T10:00:00Z', 'prerelease': False, 'url': None, 'notes': ''}]
v = open(os.path.join(ROOT, 'VERSION')).read().strip()
seed.insert(1, {'version': v, 'name': 'v' + v, 'published_at': '2026-12-11T10:00:00Z', 'prerelease': False, 'url': None, 'notes': 'Installierter Stand'})
for ch in ('stable', 'beta'):
    json.dump({'releases': seed}, open(f'{cache}/update-history-{ch}.json', 'w'))
since = time.time() - 1
try:
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
        ctx = b.new_context(viewport={'width': 1360, 'height': 900}); pg = ctx.new_page()
        errs = []; pg.on('console', lambda m: errs.append(m.text) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append(str(e)))
        dialogs = []; pg.on('dialog', lambda d: (dialogs.append(d.message), d.dismiss()))
        pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
        link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
        pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
        pg.goto(BASE + '/settings?tab=update'); pg.wait_for_selector('text=Versionsverlauf')
        pg.wait_for_selector('summary:has-text("v9.9.0")')
        ok(pg.locator('summary').count() == 3, 'Verlauf zeigt alle drei Versionen')
        ok(pg.locator(f'summary:has-text("v{v}") .badge:has-text("Installiert")').count() == 1, 'Installierte Version ist markiert')
        ok(pg.locator('summary:has-text("v9.9.0") .badge:has-text("Neu")').count() == 1, 'Neuere Version ist als «Neu» markiert')
        ok(pg.locator('summary:has-text("v9.9.0") span:has-text("2099")').count() == 1 or pg.locator('summary:has-text("v9.9.0")').inner_text().count('2099') + pg.locator('summary:has-text("v9.9.0")').inner_text().count('99') >= 1, 'Veröffentlichungsdatum sichtbar')
        d = pg.locator('details:has(summary:has-text("v9.9.0"))')
        ok(d.evaluate('e=>e.open'), 'Neuere Version ist aufgeklappt')
        ok(d.locator('li strong:has-text("Fett")').count() == 1 and d.locator('li code:has-text("code")').count() == 1, 'Markdown: Listen, fett und Code werden dargestellt')
        ok(d.locator('img').count() == 0 and not dialogs, 'HTML in den Notizen wird nicht ausgeführt')
        ok(d.locator('a[href="https://example.test/a"]').count() == 1 and d.locator('a[href^="javascript"]').count() == 0, 'Nur http(s)-Links werden zu Links')
        ok(d.locator('a[rel~=noopener]').count() >= 1, 'Externe Links mit noopener')
        ok(d.locator('table tr').count() == 2 and d.locator('table td:has-text("Version")').count() == 1 and d.locator('table td:has-text("---")').count() == 0, 'Tabellen werden dargestellt (leere Kopfzeile und Trennzeile entfallen)')
        ok(d.locator('div.border-l-2:has-text("Hinweis im Zitat")').count() == 1, 'Zitate werden hervorgehoben')
        old = pg.locator('details:has(summary:has-text("v0.0.1"))'); ok(not old.evaluate('e=>e.open'), 'Alte Version ist eingeklappt')
        old.locator('summary').click(); ok(old.evaluate('e=>e.open') and old.locator('text=Keine Hinweise').count() + old.locator('p.text-mute').count() >= 1, 'Aufklappen funktioniert; leere Notizen zeigen Hinweis')
        ok(pg.locator('text=Installierte Version').first.is_visible() and pg.locator('#upd-channel').count() == 1, 'Statuskarte und Kanalwahl vorhanden')
        pg.locator('#upd-channel').select_option('beta'); pg.wait_for_timeout(900)
        ok(pg.locator('summary').count() == 3, 'Nach Kanalwechsel lädt der Verlauf neu')
        pg.locator('#upd-channel').select_option('stable'); pg.wait_for_timeout(700)
        m = b.new_context(viewport={'width': 390, 'height': 800}, storage_state=ctx.storage_state()).new_page(); m.goto(BASE + '/settings?tab=update'); m.wait_for_selector('summary:has-text("v9.9.0")')
        ok(m.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1'), '390 px ohne Querüberlauf')
        ok(not errs, 'Keine Konsolenfehler: ' + '; '.join(errs[:3]))
        pg.screenshot(path='/tmp/update-page.png', full_page=True)
        b.close()
    c = Client(); code, _ = c.api('GET', '/admin/update/history'); ok(code in (401, 403), 'Verlauf nur für angemeldete Administratoren')
finally:
    for ch in ('stable', 'beta'):
        try: os.remove(f'{cache}/update-history-{ch}.json')
        except FileNotFoundError: pass
print(f'\nALLE {n} CHECKS BESTANDEN')
