#!/usr/bin/env bash
# Installer-Test: frische Kopie, leere Datenbank, kompletter Durchlauf, Selbstlöschung, Schutz vor erneutem Ausführen.
set -euo pipefail
SRC="$(cd "$(dirname "$0")/.." && pwd)"; T=/tmp/vt-setup; PORT=8082
pkill -f "php -S 127.0.0.1:$PORT" 2>/dev/null || true
rm -rf "$T"; mkdir -p "$T"
(cd "$SRC" && tar --exclude=./build --exclude=./storage --exclude=./.git -cf - .) | tar -xf - -C "$T"
mkdir -p "$T"/storage/{cache,tmp,backups,uploads,logs,sessions}; cp -r "$SRC/storage/.htaccess" "$T/storage/" 2>/dev/null || true
mysql -uroot -e "drop database if exists vt_setup; create database vt_setup character set utf8mb4; grant all on vt_setup.* to 'vt'@'localhost'; flush privileges;"
(cd "$T" && php -S 127.0.0.1:$PORT -t . tests/router.php >/tmp/vt-setup.log 2>&1 &) ; sleep 1
python3 - <<PY
import requests, re, os, sys
B = 'http://127.0.0.1:$PORT'; s = requests.Session(); n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
def csrf(r): return re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
def post(step, data, files=None, expect_loc=None):
    g = s.get(f'{B}/setup.php?step={step}'); d = dict(data, _csrf=csrf(g))
    r = s.post(f'{B}/setup.php?step={step}', data=d, files=files, allow_redirects=False)
    return r
r = s.get(B + '/', allow_redirects=False); ok(r.status_code == 302 and 'setup.php' in r.headers['Location'], 'ohne Installation: Weiterleitung zum Installer')
for st, txt in [('welcome', 'Willkommen'), ('requirements', 'Serveranforderungen'), ('php', 'PHP-Version')]:
    r = s.get(f'{B}/setup.php?step={st}'); ok(r.status_code == 200 and txt in r.text, f'Schritt {st} erreichbar')
r = s.get(f'{B}/setup.php?step=account', allow_redirects=False); ok(r.status_code == 302, 'späte Schritte sind vor der Datenbank gesperrt')
r = post('database', {'host': '127.0.0.1', 'port': '3306', 'name': 'vt_setup', 'user': 'vt', 'pass': 'falsch'}); ok(r.status_code == 200 and ('fehlgeschlagen' in r.text or 'Access denied' in r.text), 'falsche Zugangsdaten werden gemeldet')
r = post('database', {'host': '127.0.0.1', 'port': '3306', 'name': 'vt_setup', 'user': 'vt', 'pass': 'vtpass'}); ok(r.status_code == 302 and 'install' in r.headers['Location'], 'Datenbankverbindung')
r = post('install', {}); ok(r.status_code == 302, 'Tabellen installiert')
r = post('smtp', {'host': '127.0.0.1', 'port': '2525', 'enc': 'none', 'user': 'u', 'pass': 'p', 'from': 'noreply@example.test', 'from_name': 'Setup'}); ok(r.status_code == 302, 'SMTP gespeichert')
r = post('general', {'base_url': B, 'timezone': 'Europe/Zurich', 'lazy_cron': '1'}); ok(r.status_code == 302, 'Grundeinstellungen')
png = bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108020000009077053e0000000c4944415408d763f8cfc000000301010018dd8db00000000049454e44ae426082')
r = post('branding', {'brand_name': 'Meine Firma AG', 'brand_primary': '#e8590c', 'brand_secondary': '#0f172a', 'brand_accent': '#f59e0b', 'brand_theme': 'light', 'brand_footer': 'Meine Firma AG'}, files={'logo': ('logo.png', png, 'image/png')}); ok(r.status_code == 302, 'Branding mit Logo')
r = post('account', {'name': 'Erika Muster', 'email': 'erika@example.test', 'workspace': 'Firma'}); ok(r.status_code == 302 and 'finish' in r.headers['Location'], 'erstes Konto erstellt')
ok(os.path.isfile('$T/storage/config.php') and os.path.isfile('$T/storage/installed.lock'), 'Konfiguration und Sperrdatei geschrieben')
cfg = open('$T/storage/config.php').read(); ok("'app_key'" in cfg and "'db_name' => 'vt_setup'" in cfg, 'Konfiguration enthält Schlüssel und DB-Name')
ok(oct(os.stat('$T/storage/config.php').st_mode)[-3:] in ('640', '600'), 'Konfiguration nicht weltlesbar')
r = s.get(f'{B}/setup.php?step=finish'); ok(r.status_code == 200 and '/cron/all?key=' in r.text, 'Abschluss zeigt Cron-URL')
ok(not os.path.exists('$T/setup.php'), 'setup.php hat sich selbst gelöscht')
# Schutz vor erneutem Ausführen (auch wenn die Datei bliebe: Sperrdatei)
open('$T/setup.php', 'w').write(open('$SRC/setup.php').read())
r = requests.get(f'{B}/setup.php?step=database'); ok('gesperrt' in r.text.lower() or 'abgeschlossen' in r.text.lower() or 'bereits' in r.text.lower(), 'Installer ist nach Installation gesperrt')
r = requests.post(f'{B}/setup.php?step=database', data={'host': '127.0.0.1', 'name': 'x', 'user': 'x'}); ok('gesperrt' in r.text.lower() or 'abgeschlossen' in r.text.lower() or 'bereits' in r.text.lower(), 'auch POST wird nicht verarbeitet')
os.remove('$T/setup.php')
r = s.get(B + '/', allow_redirects=False); ok(r.status_code == 200 and 'Meine Firma AG' in r.text, 'App läuft mit eingestelltem Produktnamen, Admin ist angemeldet')
ok('232 89 12' in r.text or '#e8590c' in r.text.lower(), 'eingestellte Markenfarbe aktiv')
ok(requests.get(B + '/storage/config.php').status_code == 403, 'storage/config.php nicht abrufbar')
ok(requests.get(B + '/app/bootstrap.php').status_code == 403, 'app/ nicht abrufbar')
print(f'\nALLE {n} CHECKS BESTANDEN')
PY
pkill -f "php -S 127.0.0.1:$PORT" || true
