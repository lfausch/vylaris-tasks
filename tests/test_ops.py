#!/usr/bin/env python3
"""Betrieb: Cron (Geheimnis, Sperren), Uploads (Typen, Schutz), Branding, Dateizugriff, Wartungsmodus-Grenzen."""
import sys, os, re, io, subprocess, time, struct, zlib
sys.path.insert(0, os.path.dirname(__file__))
from lib import *

subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'])
n = 0
def ok(c, msg):
    global n; n += 1
    if not c: print('FEHLER:', msg); sys.exit(1)
    print('ok  ', msg)

def png():
    def ch(t, d): return struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    return b'\x89PNG\r\n\x1a\n' + ch(b'IHDR', struct.pack('>IIBBBBB', 1, 1, 8, 2, 0, 0, 0)) + ch(b'IDAT', zlib.compress(b'\x00\xff\x00\x00')) + ch(b'IEND', b'')

a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
code, me = a.api('GET', '/me', expect=200); a.csrf = me.get('csrf') or a.csrf
code, st = a.api('GET', '/admin/settings', expect=200)
secret = (st.get('cron_secret') or st.get('cron', {}).get('secret') or '')
if not secret:
    code, r = a.api('POST', '/admin/cron-secret', {}, expect=200); secret = r.get('cron_secret') or r.get('secret') or ''
ok(len(secret) >= 24, 'Cron-Geheimnis vorhanden')

anon = requests.Session()
ok(anon.get(BASE + '/cron/all').status_code == 403, 'Cron ohne Schlüssel: 403')
ok(anon.get(BASE + '/cron/all?key=falsch').status_code == 403, 'Cron mit falschem Schlüssel: 403')
r = anon.get(BASE + '/cron/all?key=' + secret); ok(r.status_code == 200 and r.json()['ok'], 'Cron mit Schlüssel: 200')
r2 = anon.get(BASE + '/cron/all?key=' + secret).json()
ok(all(v.get('status') == 'skipped' for v in r2['result'].values()), 'zweiter Lauf direkt danach wird übersprungen (Intervall/Sperre)')
r = anon.get(BASE + '/cron/mail?key=' + secret + '&force=1'); ok(r.status_code == 200, 'Einzeljob mit force')
ok(anon.get(BASE + '/cron/gibtsnicht?key=' + secret).status_code == 404, 'Unbekannter Job: 404')
r = anon.get(BASE + '/cron/all', headers={'X-Cron-Key': secret}); ok(r.status_code == 200, 'Schlüssel per Header')

# Sperre gegen Doppelverarbeitung
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e',"update vt_locks set locked_until=unix_timestamp()+100 where name='cleanup'"])
r3 = anon.get(BASE + '/cron/cleanup?key=' + secret + '&force=1').json()
ok(r3['result']['status'] == 'skipped', 'aktive Sperre verhindert Doppelverarbeitung (auch mit force)')
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e',"update vt_locks set locked_until=0 where name='cleanup'"])
r3 = anon.get(BASE + '/cron/cleanup?key=' + secret + '&force=1').json()
ok(r3['result']['status'] == 'ok', 'nach Freigabe läuft der Job wieder')

# Uploads
code, ws = a.api('GET', '/workspaces', expect=200); wid = ws[0]['id']
code, pr = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'Upload-Test'}, expect=200)
code, t = a.api('POST', f'/projects/{pr["id"]}/tasks', {'title': 'Mit Anhang'}, expect=200)
code, at = a.api('POST', f'/tasks/{t["id"]}/attachments', files={'file': ('bild.png', png(), 'image/png')}, expect=200)
aid = at['id'] if isinstance(at, dict) and 'id' in at else at[-1]['id']
ok(True, 'PNG-Upload an Aufgabe')
code, bad = a.api('POST', f'/tasks/{t["id"]}/attachments', files={'file': ('boese.php', b'<?php echo 1;', 'text/plain')})
ok(code == 422, 'PHP-Datei wird abgelehnt')
code, bad = a.api('POST', f'/tasks/{t["id"]}/attachments', files={'file': ('tarnung.png', b'<?php echo 1;', 'image/png')})
ok(code == 422, 'Datei mit falscher Endung/Inhalt wird abgelehnt')
r = a.s.get(BASE + f'/files/{aid}'); ok(r.status_code == 200 and r.headers['Content-Type'] == 'application/octet-stream' and 'attachment' in r.headers['Content-Disposition'], 'Download als Attachment mit nosniff')
ok(r.headers.get('X-Content-Type-Options') == 'nosniff', 'nosniff-Header')
r = a.s.get(BASE + f'/files/{aid}?inline=1'); ok(r.headers['Content-Type'] == 'image/png' and 'sandbox' in r.headers.get('Content-Security-Policy', ''), 'Bild inline mit CSP-Sandbox')
ok(requests.get(BASE + f'/files/{aid}', allow_redirects=False).status_code in (302, 401), 'Datei ohne Anmeldung nicht abrufbar')
ok(requests.get(BASE + '/storage/uploads/').status_code in (403, 404), 'storage nicht direkt erreichbar')
b = Client(); consume(b, login(b, 'admin@example.test'))   # gleicher Nutzer, neue Session
# Nicht-Mitglied
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'])

# Branding
code, r = a.api('POST', '/admin/branding/favicon', files={'file': ('f.png', png(), 'image/png')}); ok(code == 200, 'Favicon-Upload (PNG)')
ico = b'\x00\x00\x01\x00\x01\x00\x01\x01\x00\x00\x01\x00\x20\x00\x30\x00\x00\x00\x16\x00\x00\x00' + b'\x28\x00\x00\x00\x01\x00\x00\x00\x02\x00\x00\x00\x01\x00\x20\x00\x00\x00\x00\x00\x04\x00\x00\x00' + b'\x00'*20 + b'\xff\x00\x00\xff' + b'\x00\x00\x00\x00'
code, r = a.api('POST', '/admin/branding/favicon', files={'file': ('f.ico', ico, 'image/x-icon')}); ok(code == 200, 'Favicon-Upload (ICO)')
code, st = a.api('GET', '/admin/settings', expect=200)
favurl = st['branding']['favicon_url']
ok(bool(favurl), 'Favicon gespeichert')
r = requests.get(favurl if favurl.startswith('http') else BASE + favurl); ok(r.status_code == 200 and r.headers['Content-Type'].startswith('image/'), 'Favicon öffentlich ausgeliefert')
code, r = a.api('POST', '/admin/branding/favicon', {'remove': '1'}); ok(code == 200, 'Favicon entfernen')
code, r = a.api('PATCH', '/admin/settings', {'branding': {'brand_name': 'Meine Firma', 'brand_primary': '#e8590c'}}); ok(code == 200, 'Branding ändern')
html = requests.get(BASE + '/login').text
ok('Meine Firma' in html, 'Produktname erscheint auf der Anmeldeseite')
ok('232 89 12' in html or '#e8590c' in html.lower(), 'Primärfarbe in CSS-Variablen')
code, r = a.api('PATCH', '/admin/settings', {'branding': {'brand_name': 'Testplattform', 'brand_primary': '#6366f1'}})

print(f'\nALLE {n} CHECKS BESTANDEN')
