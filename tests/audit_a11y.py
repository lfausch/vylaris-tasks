#!/usr/bin/env python3
"""Barrierefreiheits- und Layout-Audit: axe-core über alle Seiten (hell/dunkel, Desktop/Mobil), Überlauf, Konsolenfehler.
Aufruf: python3 tests/audit_a11y.py [--strict]   (strict: Exit 1 bei kritischen/ernsten Befunden)"""
import sys, os, re, time, json, collections, subprocess
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright
AXE = open('/tmp/axe/node_modules/axe-core/axe.min.js').read()
STRICT = '--strict' in sys.argv
DETAIL = next((x.split('=', 1)[1] for x in sys.argv if x.startswith('--detail=')), None); detail = set()
ONLY = next((x.split('=', 1)[1].split(',') for x in sys.argv if x.startswith('--only=')), None)
since = time.time() - 1
a = Client(); consume(a, login(a, 'admin@example.test')); code, me = a.api('GET', '/me', expect=200)
wss = a.api('GET', '/workspaces', expect=200)[1]; ws = next((w for w in wss if w.get('name')), wss[0])
prj = a.api('GET', f'/workspaces/{ws["id"]}/projects', expect=200)[1]
PAGES = ['/', '/my-tasks', f'/w/{ws["id"]}', f'/w/{ws["id"]}/tasks', f'/w/{ws["id"]}/chat', f'/w/{ws["id"]}/team', f'/w/{ws["id"]}/settings']
if prj: PAGES.append(f'/w/{ws["id"]}/p/{prj[0]["id"]}')
PAGES += ['/chat', '/assistant', '/absences', '/notifications', '/inbox', '/settings?tab=profile', '/settings?tab=ai', '/settings?tab=update', '/settings?tab=users', '/settings?tab=smtp', '/settings?tab=branding']
res = collections.defaultdict(lambda: collections.defaultdict(list)); over = []; errs = []
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    for vp, (w, h) in {'desktop': (1360, 900), 'mobil': (390, 800)}.items():
        if ONLY and vp not in ONLY: continue
        subprocess.run(['mysql', '-uvt', '-pvtpass', 'vt_dev', '-e', 'delete from vt_rate_limits'], capture_output=True)
        ctx = b.new_context(viewport={'width': w, 'height': h}); pg = ctx.new_page()
        pg.on('console', lambda m: errs.append((vp, pg.url, m.text)) if m.type == 'error' else None); pg.on('pageerror', lambda e: errs.append((vp, pg.url, str(e))))
        pg.goto(BASE + '/login'); pg.fill('input[name=email]', 'admin@example.test'); pg.click('button:has-text("Anmeldelink senden")'); pg.wait_for_selector('text=Prüfe dei')
        link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(latest_mail('admin@example.test', since))).group(1)
        pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard')
        for path in PAGES:
            for theme in ('hell', 'dunkel'):
                pg.goto(BASE + path); pg.wait_for_timeout(1400)
                pg.evaluate("t => document.documentElement.classList.toggle('dark', t === 'dunkel')", theme)
                pg.wait_for_timeout(150)
                if theme == 'hell' and pg.evaluate('document.documentElement.scrollWidth > document.documentElement.clientWidth + 1 || document.body.scrollWidth > window.innerWidth + 1'): over.append((vp, path))
                pg.evaluate(AXE)
                r = pg.evaluate("() => axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','best-practice']})")
                for v in r['violations']:
                    if DETAIL and v['id'] == DETAIL:
                        for nd in v['nodes'][:40]: detail.add((path, nd['html'][:150].replace('\n', ' '), (nd['any'] + nd['all'] + nd['none'])[0]['message'][:110] if (nd['any'] + nd['all'] + nd['none']) else ''))
                    res[(v['id'], v['impact'])][f'{vp}/{theme}'].append((path, len(v['nodes']), v['nodes'][0]['target'][0][:90], v['help']))
        ctx.close()
    b.close()
print('== Befunde (Regel, Schweregrad): Seiten x Variante')
bad = 0
for (rid, imp), d in sorted(res.items(), key=lambda kv: ['critical', 'serious', 'moderate', 'minor'].index(kv[0][1] or 'minor')):
    tot = sum(len(v) for v in d.values()); ex = next(iter(d.values()))[0]
    print(f'{imp:9} {rid:28} {tot:3} Treffer | {ex[3]} | z.B. {ex[0]}: {ex[2]}')
    if imp in ('critical', 'serious'): bad += tot
[print('DETAIL', d) for d in sorted(detail)]
print('== Horizontaler Überlauf:', over or 'keiner')
print('== Konsolenfehler:', len(errs)); [print('  ', e) for e in errs[:8]]
print('Kritische/ernste Befunde:', bad)
if STRICT and (bad or over or errs): sys.exit(1)
