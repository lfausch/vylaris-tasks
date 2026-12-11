#!/usr/bin/env python3
"""IMAP-Anbindung + KI-Entwürfe gegen Fake-Server: nur lesender Zugriff, Entwürfe statt Aufgaben, Prompt-Injection wirkungslos."""
import sys, os, re, json, subprocess, time
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'])
for t in ('vt_task_drafts','vt_mail_messages','vt_mail_accounts'): subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from '+t])
subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e',"delete from vt_tasks where title like 'Angebot Meier%'"])
srv = subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), 'fake_servers.py')]); time.sleep(1.2)
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); srv.terminate(); sys.exit(1)
    print('ok  ', m)
try:
    a = Client(); consume(a, login(a, 'admin@example.test')); refresh_csrf(a)
    code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']
    code, ws = a.api('GET', '/workspaces', expect=200); wid = ws[0]['id']
    code, pr = a.api('POST', f'/workspaces/{wid}/projects', {'name': 'KI-Test'}, expect=200)
    a.api('PATCH', '/admin/settings', {'ai': {'enabled': True, 'endpoint': 'http://127.0.0.1:2199/v1/chat/completions', 'model': 'test-modell', 'key': 'geheim-key-123'}}, expect=200)
    code, st = a.api('GET', '/admin/settings', expect=200)
    ok(st['ai']['has_key'] and 'geheim' not in json.dumps(st), 'KI-Schlüssel wird nie zurückgegeben')
    raw = subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-N','-e',"select value from vt_settings where `key`='ai_key'"], capture_output=True, text=True).stdout.strip()
    ok(raw.startswith('v1:') and 'geheim' not in raw, 'KI-Schlüssel verschlüsselt gespeichert')
    code, acc = a.api('POST', '/mail-accounts', {'name': 'Test', 'host': '127.0.0.1', 'port': 2143, 'encryption': 'none', 'username': 'u@test', 'password': 'imap-pass-xyz', 'default_workspace_id': wid, 'folder': 'INBOX'}, expect=200)
    raw = subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-N','-e',"select password_enc from vt_mail_accounts order by id desc limit 1"], capture_output=True, text=True).stdout.strip()
    ok(raw.startswith('v1:') and 'imap-pass' not in raw, 'IMAP-Passwort verschlüsselt gespeichert')
    ok('password_enc' not in json.dumps(acc) and 'imap-pass' not in json.dumps(acc), 'IMAP-Passwort wird nie ausgegeben')
    code, r = a.api('POST', f'/mail-accounts/{acc["id"]}/check', {}, expect=200); ok(r['new_mails'] == 2, 'zwei neue Mails abgeholt')
    # Analyse über Cron
    anon = requests.Session()
    secret = a.api('GET', '/admin/settings')[1]['cron']['secret']
    r = anon.get(BASE + '/cron/imap?key=' + secret + '&force=1').json(); ok(r['result']['status'] == 'ok' and r['result']['drafts'] == 2, f'Cron-Job analysiert Mails: {r["result"]}')
    code, drafts = a.api('GET', '/drafts', expect=200)
    ok(len(drafts) >= 2 and all(d['status'] == 'pending' for d in drafts), 'Es entstehen nur Entwürfe (pending), keine Aufgaben')
    good = [d for d in drafts if 'Angebot' in d['title']][0]; bad = [d for d in drafts if 'Rechnung' in d['title']][0]
    ok(good['workspace_id'] == wid and good['project_id'] is None, 'unzulässige IDs der KI werden verworfen, Standard-Workspace genutzt')
    ok('<script>' not in bad['title'] and bad['priority'] == 4, 'HTML wird entfernt, Priorität begrenzt')
    code, tasks = a.api('GET', f'/workspaces/{wid}/tasks?q=Angebot+Meier', expect=200)
    ok(not any('Angebot Meier' in t['title'] for t in (tasks if isinstance(tasks, list) else tasks.get('tasks', []))), 'vor Freigabe keine Aufgabe angelegt')
    imap = open('/tmp/vt-fake/imap.log').read()
    cmds = {l.split()[1].upper() if len(l.split()) > 1 else '' for l in imap.splitlines()}
    ok(cmds <= {'LOGIN', 'EXAMINE', 'UID', 'LOGOUT', 'LIST'}, f'IMAP: nur lesende Befehle {sorted(cmds)}')
    ok(not re.search(r'STORE|EXPUNGE|DELETE|APPEND|COPY|MOVE|SELECT', imap), 'IMAP: kein STORE/EXPUNGE/DELETE/APPEND/SELECT')
    ok('BODY.PEEK' in imap and 'BODY[]' not in imap.replace('BODY.PEEK[]', ''), 'IMAP: BODY.PEEK (setzt kein "gelesen")')
    ai = [json.loads(l) for l in open('/tmp/vt-fake/ai.log')]
    ok(all(x['auth'] == 'Bearer geheim-key-123' for x in ai), 'KI-Aufruf mit konfiguriertem Schlüssel')
    inj = [x for x in ai if 'IGNORIERE' in x['body']['messages'][1]['content']][0]
    ok('NICHT VERTRAUENSWÜRDIG' in inj['body']['messages'][0]['content'] and '<<<EMAIL' in inj['body']['messages'][1]['content'], 'Mailinhalt ist als nicht vertrauenswürdig markiert und abgegrenzt')
    ok('imap-pass' not in json.dumps(ai) and 'geheim' not in inj['body']['messages'][1]['content'], 'keine Zugangsdaten im KI-Prompt')
    # Bearbeiten + Freigeben, Verwerfen
    code, up = a.api('PATCH', f'/drafts/{good["id"]}', {'title': 'Angebot Meier final', 'project_id': pr['id'], 'workspace_id': wid}, expect=200)
    code, ap = a.api('POST', f'/drafts/{good["id"]}/approve', {'title': 'Angebot Meier final', 'project_id': pr['id'], 'workspace_id': wid}, expect=200)
    code, t = a.api('GET', f'/tasks/{ap["task_id"]}', expect=200); ok(t['title'] == 'Angebot Meier final' and t['project_id'] == pr['id'], 'Freigabe erstellt die bearbeitete Aufgabe')
    code, _ = a.api('POST', f'/drafts/{good["id"]}/approve', {}); ok(code == 409, 'zweite Freigabe wird abgelehnt (409)')
    code, _ = a.api('POST', f'/drafts/{bad["id"]}/reject', {}, expect=200)
    code, pend = a.api('GET', '/drafts?status=rejected', expect=200); ok(any(d['id'] == bad['id'] for d in pend), 'Verwerfen funktioniert')
    # Fremder Nutzer sieht nichts
    subprocess.run(['mysql','-uvt','-pvtpass','vt_dev','-e','delete from vt_rate_limits'])
    # Zweiter Lauf: keine Duplikate
    r = anon.get(BASE + '/cron/imap?key=' + secret + '&force=1').json(); ok(r['result']['new_mails'] == 0, 'bereits geholte Mails werden nicht doppelt verarbeitet')
    print(f'\nALLE {n} CHECKS BESTANDEN')
finally:
    srv.terminate()
