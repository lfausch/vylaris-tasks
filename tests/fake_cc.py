#!/usr/bin/env python3
"""Fake-IMAP (2143) mit Mails aus /tmp/vt-fake/cc_mails.json und Fake-KI (2199) für die CC-Planung und den Chat-Assistenten."""
import socketserver, threading, json, os, re, http.server
os.makedirs('/tmp/vt-fake', exist_ok=True)
for f in ('imap.log', 'cc_ai.log'): open('/tmp/vt-fake/' + f, 'w').close()
def mails():
    try: return {int(k): v for k, v in json.load(open('/tmp/vt-fake/cc_mails.json')).items()}
    except Exception: return {}

class Imap(socketserver.StreamRequestHandler):
    def w(self, s): self.wfile.write(s.encode() if isinstance(s, str) else s)
    def handle(self):
        self.w('* OK fake imap ready\r\n')
        for raw in self.rfile:
            line = raw.decode().strip(); open('/tmp/vt-fake/imap.log', 'a').write(line + '\n')
            tag, _, cmd = line.partition(' '); u = cmd.upper(); M = mails()
            if u.startswith('LOGIN'): self.w(f'{tag} OK logged in\r\n')
            elif u.startswith('EXAMINE'): self.w(f'* {len(M)} EXISTS\r\n* OK [UIDVALIDITY 88] ok\r\n* OK [UIDNEXT {max(M or {0: 0}) + 1}] ok\r\n{tag} OK [READ-ONLY] done\r\n')
            elif u.startswith('UID SEARCH'): self.w('* SEARCH ' + ' '.join(str(k) for k in sorted(M)) + f'\r\n{tag} OK done\r\n')
            elif u.startswith('UID FETCH'):
                uid = int(cmd.split()[2]); m = M[uid].encode()
                self.w(f'* {uid} FETCH (UID {uid} BODY[] {{{len(m)}}}\r\n'); self.w(m); self.w(f')\r\n{tag} OK done\r\n')
            elif u.startswith('LOGOUT'): self.w(f'* BYE\r\n{tag} OK bye\r\n'); return
            elif u.startswith('LIST'): self.w(f'* LIST (\\HasNoChildren) "/" "INBOX"\r\n{tag} OK done\r\n')
            else: self.w(f'{tag} BAD nicht erlaubt\r\n')

def ctx_of(user):
    m = re.search(r'KONTEXT \(vertrauenswürdig\):\n(.*?)\n\nE-MAIL', user, re.S)
    return json.loads(m.group(1)) if m else {}

def plan(user):
    ctx = ctx_of(user); ws = ctx['workspaces']
    w = [x for x in ws if any(p['name'] == 'Website' for p in x['projects'])][0]
    web = [p for p in w['projects'] if p['name'] == 'Website'][0]['project_id']
    sup = [p for p in w['projects'] if p['name'] == 'Support'][0]['project_id']
    to = [m for m in w['members'] if m['in_mail'] == 'to']
    if 'PLAN-KAPUTT' in user: return 'Das ist kein JSON, sondern Prosa.'
    if 'PLAN-NIX' in user: return json.dumps({'summary': 'Nur eine Information.', 'tasks': [], 'questions': []})
    if 'PLAN-ANGRIFF' in user:
        return json.dumps({'summary': 'x', 'tasks': [{'title': '<script>alert(1)</script>Seite prüfen', 'description': '<img src=x onerror=alert(1)>Text', 'project_id': 999999, 'assignee_id': 424242, 'priority': 99, 'due_date': '2001-01-01', 'estimate_minutes': 99999999,
                      'subtasks': [{'title': '<b>Unter</b>'}], 'reason': 'x'}], 'questions': [], 'actions': [{'type': 'delete_all'}, {'type': 'send_mail', 'to': 'evil@example.org'}]})
    if 'PLAN-FRAGE' in user:
        return json.dumps({'summary': 'x', 'tasks': [
            {'title': 'Banner austauschen', 'description': 'Neues Banner einbauen', 'project_id': web, 'assignee_id': to[0]['user_id'], 'priority': 2, 'due_date': '2099-01-15', 'estimate_minutes': 60, 'confident': True, 'reason': 'Termin geschätzt'},
            {'title': 'Kundenanfrage beantworten', 'description': 'Antwort an Firma Muster', 'project_id': None, 'assignee_id': to[0]['user_id'], 'priority': 3, 'due_date': '2099-01-12', 'estimate_minutes': 45, 'confident': False}],
            'questions': ['Gehört die Kundenanfrage zu Website oder Support?']})
    # PLAN-A: je Empfänger im An-Feld eine Aufgabe mit Unteraufgaben
    return json.dumps({'summary': 'Zwei Aufgaben', 'tasks': [{'title': 'Angebot Meier prüfen', 'description': 'Preise und Termine prüfen.\n\nBis Freitag fertig.', 'project_id': web, 'assignee_id': m['user_id'], 'priority': 3, 'start_date': '2099-01-05', 'due_date': '2099-01-09',
        'estimate_minutes': 120, 'subtasks': [{'title': 'Preise abgleichen', 'estimate_minutes': 60}, {'title': 'Termine bestätigen', 'estimate_minutes': 30}], 'confident': True, 'reason': 'Termin aus der Mail'} for m in to], 'questions': []})

class Ai(http.server.BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        msgs = body['messages']; user = msgs[-1]['content'] if isinstance(msgs[-1]['content'], str) else ''
        open('/tmp/vt-fake/cc_ai.log', 'a').write(json.dumps({'body': body}) + '\n')
        if body.get('tools'):  # Chat-Assistent
            if msgs[-1]['role'] == 'tool': msg = {'role': 'assistant', 'content': 'Habe die Aufgabe angelegt.'}
            else:
                u = [m['content'] for m in msgs if m['role'] == 'user'][-1]
                p = int(re.search(r'project=(\d+)', u).group(1)); t = re.search(r'title=([^|]+)\|', u).group(1)
                msg = {'role': 'assistant', 'content': None, 'tool_calls': [{'id': 'c1', 'type': 'function', 'function': {'name': 'create_task', 'arguments': json.dumps({'project_id': p, 'title': t, 'priority': 3})}}]}
        else:
            msg = {'role': 'assistant', 'content': '```json\n' + plan(user) + '\n```' if user.startswith('KONTEXT') else plan(user)}
        data = json.dumps({'choices': [{'message': msg}]}).encode()
        self.send_response(200); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(data))); self.end_headers(); self.wfile.write(data)

class TS(socketserver.ThreadingTCPServer): allow_reuse_address = True; daemon_threads = True
threading.Thread(target=TS(('127.0.0.1', 2143), Imap).serve_forever, daemon=True).start()
http.server.ThreadingHTTPServer(('127.0.0.1', 2199), Ai).serve_forever()
