#!/usr/bin/env python3
"""Mehrere KI-Modelle: anlegen, Zwecken zuordnen, Schlüssel, Auflösung je Zweck, Aufrufe gehen an das richtige Modell."""
import sys, os, re, json, subprocess, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
import requests
def sql(q): return subprocess.run(['mysql', '-uvt', '-pvtpass', '--default-character-set=utf8mb4', 'vt_dev', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
def php(expr):
    code = f"define('APP_ROOT','{ROOT}'); require APP_ROOT.'/app/bootstrap.php'; \\VT\\Core\\Config::load(); \\VT\\Core\\DB::connect((string)\\VT\\Core\\Config::get('db_host'), (string)\\VT\\Core\\Config::get('db_name'), (string)\\VT\\Core\\Config::get('db_user'), (string)\\VT\\Core\\Config::get('db_pass'), (int)\\VT\\Core\\Config::get('db_port', 3306)); echo json_encode({expr});"
    return json.loads(subprocess.run(['php', '-r', code], capture_output=True, text=True, cwd=ROOT).stdout)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)
sql('delete from vt_rate_limits; delete from vt_locks; delete from vt_ai_jobs')
subprocess.run('pkill -f fake_ai_tools.py', shell=True); time.sleep(0.5)
srv = subprocess.Popen([sys.executable, os.path.join(ROOT, 'tests', 'fake_ai_tools.py')]); time.sleep(1.0)
LOG = '/tmp/vt-fake/ai-tools.log'
def last_call():
    rows = [json.loads(l) for l in open(LOG) if l.strip()]; return rows[-1] if rows else None
try:
    a = Client(); consume(a, login(a, 'admin@example.test')); code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']
    EP = 'http://127.0.0.1:2199/v1'
    def settings(ai): return a.api('PATCH', '/admin/settings', {'ai': ai}, expect=200)[1]['ai']
    ai = settings({'enabled': True, 'endpoint': EP, 'model': 'std-modell', 'key': 'std-key', 'models': [], 'purposes': {}})
    ok(ai['models'] == [] and set(ai['purposes']) == {'assistant', 'listen', 'mail', 'handover'}, 'Ohne Zusatzmodelle: leere Liste, alle Zwecke vorhanden')
    ok(php("\\VT\\Services\\MailAiService::resolve('listen')")['model'] == 'std-modell', 'Ohne Zuordnung gilt das Standardmodell')

    ai = settings({'models': [
        {'id': 'aaaaaa01', 'name': 'Schnell', 'model': 'schnell-1', 'endpoint': ''},
        {'id': 'bbbbbb02', 'name': 'Stark', 'model': 'stark-2', 'endpoint': EP, 'key': 'eigener-key'},
        {'id': '', 'name': 'Leer', 'model': ''},
    ], 'purposes': {'listen': 'aaaaaa01', 'mail': 'aaaaaa01', 'assistant': 'bbbbbb02', 'handover': 'gibtsnicht'}})
    ok([m['id'] for m in ai['models']] == ['aaaaaa01', 'bbbbbb02'], 'Modell ohne Namen des Modells wird verworfen, IDs bleiben stabil')
    ok(ai['purposes'] == {'assistant': 'bbbbbb02', 'listen': 'aaaaaa01', 'mail': 'aaaaaa01', 'handover': ''}, 'Zuordnung gespeichert, unbekanntes Modell entfernt')
    ok('eigener-key' not in json.dumps(ai) and ai['models'][1]['has_key'] and not ai['models'][0]['has_key'], 'Schlüssel werden nie ausgegeben, nur «hinterlegt»')
    ok('eigener-key' not in sql("select value from vt_settings where `key`='ai_models'"), 'Schlüssel liegen verschlüsselt in der Datenbank')

    # Schlüssel bleibt erhalten, wenn er beim Speichern fehlt
    ai = settings({'models': [dict(m, key='') for m in ai['models']], 'purposes': ai['purposes']})
    ok(ai['models'][1]['has_key'], 'Leeres Schlüsselfeld lässt den gespeicherten Schlüssel unverändert')
    r = php("array_map(fn($p) => \\VT\\Services\\MailAiService::resolve($p), ['assistant','listen','mail','handover'])")
    ok([x['model'] for x in r] == ['stark-2', 'schnell-1', 'schnell-1', 'std-modell'], 'Auflösung je Zweck: ' + str([x['model'] for x in r]))
    ok(r[1]['endpoint'] == EP and r[1]['key'] == r[3]['key'] != '', 'Ohne eigenen Endpunkt gelten Adresse und Schlüssel des Standards')
    ok(r[0]['key'] != r[3]['key'] and r[0]['key'] != '', 'Mit eigenem Endpunkt gilt der eigene Schlüssel')

    # Aufrufe gehen an das richtige Modell
    open(LOG, 'w').close()
    code, t = a.api('POST', '/admin/ai-test', {'model_id': 'aaaaaa01'}, expect=200); c = last_call()
    ok(c and c['body']['model'] == 'schnell-1' and c['auth'] == 'Bearer std-key', 'Test eines Zusatzmodells nutzt dessen Modellnamen (und den Standard-Schlüssel)')
    a.api('POST', '/admin/ai-test', {'model_id': 'bbbbbb02'}, expect=200); c = last_call()
    ok(c['body']['model'] == 'stark-2' and c['auth'] == 'Bearer eigener-key', 'Modell mit eigenem Schlüssel nutzt diesen')
    a.api('POST', '/admin/ai-test', {}, expect=200); ok(last_call()['body']['model'] == 'std-modell', 'Ohne model_id wird das Standardmodell getestet')

    a.api('PATCH', '/admin/settings', {'assistant': {'enabled': True, 'mode': 'direct', 'listen': True}}, expect=200)
    DM = a.api('GET', '/assistant/channel', expect=200)[1]['id']
    code, m = a.api('POST', f'/chat/channels/{DM}/messages', {'body': 'Hallo Assistent, bitte kurz'}, expect=200)
    open(LOG, 'w').close(); a.api('POST', f'/assistant/jobs/{m["ai_job"]}/run', {}, expect=200)
    ok(last_call()['body']['model'] == 'stark-2', 'Der Assistent im Chat arbeitet mit dem zugeordneten Modell')
    chans = a.api('GET', '/chat/channels', expect=200)[1]; G = [c for c in chans if c['type'] == 'global'][0]['id']
    secret = a.api('GET', '/admin/settings')[1]['cron']['secret']
    a.api('POST', f'/chat/channels/{G}/messages', {'body': 'Hat jemand eine Idee für die Planung nächste Woche im Team?'}, expect=200)
    open(LOG, 'w').close(); sql("update vt_ai_jobs set created_at=date_sub(now(), interval 2 minute) where status='pending'"); sql('delete from vt_locks')
    requests.get(f'{BASE}/cron/assistant?key={secret}&force=1')
    ok(last_call() and last_call()['body']['model'] == 'schnell-1', 'Mitlesen arbeitet mit dem zugeordneten Modell')

    # Modell löschen -> Zweck fällt auf Standard zurück
    ai = settings({'models': [ai['models'][1]], 'purposes': {'assistant': 'bbbbbb02', 'listen': 'aaaaaa01'}})
    ok(ai['purposes']['listen'] == '' and php("\\VT\\Services\\MailAiService::resolve('listen')")['model'] == 'std-modell', 'Gelöschtes Modell: Zweck nutzt wieder das Standardmodell')

    # Validierung und Rechte
    code, _ = a.api('PATCH', '/admin/settings', {'ai': {'models': [{'model': 'x', 'endpoint': 'ftp://böse'}]}}); ok(code == 422, 'Ungültiger Endpunkt eines Modells wird abgelehnt (422)')
    ok(len(settings({'models': [{'model': f'm{i}', 'name': f'M{i}'} for i in range(20)]})['models']) == 12, 'Höchstens 12 Zusatzmodelle')
    settings({'models': [], 'purposes': {}})
    bob = Client(); BOB = f'mdl{int(time.time())}@example.test'
    ok(bob.api('PATCH', '/admin/settings', {'ai': {'models': []}})[0] in (401, 403), 'Ohne Anmeldung/Adminrechte nicht änderbar')
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
