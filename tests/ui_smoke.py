#!/usr/bin/env python3
"""Browser-Smoke-Test (Playwright/Chrome): Anmeldung per Magic Link, alle Seiten laden, Konsolenfehler sammeln, Screenshots."""
import sys, os, re, time, json
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
from playwright.sync_api import sync_playwright

OUT = '/tmp/vt-shots'; os.makedirs(OUT, exist_ok=True)
EMAIL = os.environ.get('VT_EMAIL', 'admin@example.test')
errors = []
import subprocess
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'],check=False)

def main():
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
        ctx = b.new_context(viewport={'width': 1440, 'height': 900})
        pg = ctx.new_page()
        pg.on('console', lambda m: errors.append(('console', pg.url, m.text)) if (m.type == 'error' or 'Alpine' in m.text) else None)
        pg.on('pageerror', lambda e: errors.append(('pageerror', pg.url, str(e))))
        since = time.time() - 1
        pg.goto(BASE + '/login'); pg.fill('input[name=email]', EMAIL); pg.click('button:has-text("Anmeldelink senden")')
        pg.wait_for_selector('text=Prüfe dein Postfach')
        mail = latest_mail(EMAIL, since); link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(mail)).group(1)
        pg.goto(link); pg.click('button:has-text("Jetzt anmelden")'); pg.wait_for_selector('text=Dashboard', timeout=8000)
        pg.wait_for_timeout(800); pg.screenshot(path=OUT + '/dashboard.png')
        info = pg.evaluate('() => ({ws: VT.boot.workspaces.map(w=>w.id)})')
        wid = info['ws'][0]
        pages = ['/', '/my-tasks', f'/w/{wid}', f'/w/{wid}/tasks', f'/w/{wid}/settings', '/chat', f'/w/{wid}/chat', '/notifications', '/inbox', '/settings', '/settings?tab=api', '/settings?tab=branding', '/settings?tab=smtp', '/settings?tab=cron', '/settings?tab=users', '/settings?tab=update', '/api-docs']
        for u in pages:
            pg.goto(BASE + u); pg.wait_for_load_state('load'); pg.wait_for_timeout(900)
            name = re.sub(r'[^a-z0-9]+', '_', u.strip('/').lower()) or 'home'
            pg.screenshot(path=f'{OUT}/{name}.png')
            print('geladen', u)
        # Projekt
        projs = pg.evaluate(f"() => fetch(VT.url('api/v1/workspaces/{wid}/projects')).then(r=>r.json()).then(j=>j.data.map(p=>p.id))")
        if not projs:
            pid = pg.evaluate(f"""async () => {{
              const post = (u,b) => VT.post(u,b);
              const p = await post('/workspaces/{wid}/projects', {{name:'UI-Testprojekt', start_date:'2026-12-01', end_date:'2027-01-31'}});
              const a = await post('/projects/'+(p.id||p.data.id)+'/tasks', {{title:'Konzept', priority:3, due_date:'2026-12-20', start_date:'2026-12-14'}});
              const b = await post('/projects/'+(p.id||p.data.id)+'/tasks', {{title:'Umsetzung', due_date:'2026-12-30'}});
              await post('/projects/'+(p.id||p.data.id)+'/tasks', {{title:'Wireframes', parent_id:(a.id||a.data.id)}});
              return p.id||p.data.id;
            }}""")
            projs = [pid]
        pid = projs[0]
        for tab in ['tasks', 'overview', 'chat', 'files']:
            pg.goto(f'{BASE}/w/{wid}/p/{pid}?tab={tab}'); pg.wait_for_load_state('load'); pg.wait_for_timeout(700); pg.screenshot(path=f'{OUT}/project_{tab}.png'); print('Projekt', tab)
        # Ansichten
        pg.goto(f'{BASE}/w/{wid}/p/{pid}?tab=tasks'); pg.wait_for_load_state('load')
        for v in ['Board', 'Zeitleiste', 'Struktur', 'Abhängigkeiten', 'Liste']:
            pg.locator(f'.seg button:has-text("{v}")').first.click(); pg.wait_for_timeout(900); pg.screenshot(path=f'{OUT}/view_{v}.png'); print('Ansicht', v)
        # Aufgaben-Detail
        pg.locator('.task-row button.truncate').first.click(); pg.wait_for_selector('aside.drawer textarea', timeout=5000); pg.wait_for_timeout(800); pg.screenshot(path=OUT + '/drawer.png'); print('Drawer offen')
        b.close()
    real = [e for e in errors if 'favicon' not in e[2]]
    for e in real: print('FEHLER', e)
    print('Konsolenfehler:', len(real))
    return 1 if real else 0

sys.exit(main())
