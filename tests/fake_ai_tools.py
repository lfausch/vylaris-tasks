#!/usr/bin/env python3
"""Fake-KI-Endpunkt mit Werkzeugaufrufen (Port 2199). Das Verhalten wird durch Markierungen in der letzten Nutzernachricht gesteuert,
z. B. «ANLEGEN project=5». Protokoll aller Anfragen: /tmp/vt-fake/ai-tools.log."""
import json, re, os, http.server
os.makedirs('/tmp/vt-fake', exist_ok=True); open('/tmp/vt-fake/ai-tools.log', 'w').close()

def ids(s, key):
    m = re.search(key + r'=([\d,]+)', s); return [int(x) for x in m.group(1).split(',')] if m else []
def one(s, key, d=0):
    v = ids(s, key); return v[0] if v else d

def plan(user, sysmsg):
    if 'MITLESEN (WICHTIG' in sysmsg:
        if 'WERHATZEIT' in user: return [[('workload', {'workspace_id': one(user, 'ws')})]], 'Marie hat am meisten Luft. Soll ich dafür eine Aufgabe anlegen?'
        if 'SCHREIBVERSUCH' in user: return [[('update_task', {'task_id': one(user, 'task'), 'title': 'Heimlich geändert'})]], 'Geändert.'
        if 'LAUT' in user: return [], 'Ich melde mich zu Wort.'
        return [], 'KEINE_ANTWORT'
    p, t, u, ch = one(user, 'project'), one(user, 'task'), one(user, 'user'), one(user, 'channel')
    if 'PLANWERK' in user:
        w = one(user, 'ws'); fremd = one(user, 'fremd')
        return [[('plan_work', {'workspace_id': w, 'project_name': 'Zeit-Kurse', 'tasks': [
            {'title': 'Kursinhalt OSI-Layer ausarbeiten', 'description': 'Ziel: Kursunterlagen.', 'priority': 3, 'estimate_minutes': 480, 'assignee_id': u, 'subtasks': ['Layer 1-2', 'Layer 3-4', 'Layer 5-7']},
            {'title': 'Kurse vermarkten', 'priority': 2, 'assignee_id': fremd},
            {'title': 'Weitere Kursideen sammeln'}]})]], 'Angelegt.'
    if 'ANLEGEN' in user:
        return [[('create_task', {'project_id': p, 'title': 'Assistent-Aufgabe', 'description': 'Erste Zeile\n\nZweiter Absatz', 'priority': 3, 'due_date': '2026-12-20'}), ('list_tasks', {'project_id': p, 'open': True})]], 'Aufgabe angelegt.'
    if 'AENDERN' in user:
        return [[('update_task', {'task_id': t, 'title': 'Neu benannt', 'priority': 4})]], 'Aufgabe geändert.'
    if 'ZUWEISEN' in user:
        return [[('assign_tasks', {'assignments': [{'task_id': x, 'assignee_id': u} for x in ids(user, 'tasks')]})]], 'Zugewiesen.'
    if 'LOESCHEN' in user:
        return [[('delete_task', {'task_id': t})]], 'Zum Löschen brauche ich deine Bestätigung.'
    if 'MASSE' in user:
        return [[('bulk_update_tasks', {'task_ids': ids(user, 'tasks'), 'priority': 1})]], 'Sammeländerung wartet auf Bestätigung.'
    if 'MAILTAINT' in user:
        return [[('search_mails', {'q': ''})], [('update_task', {'task_id': t, 'title': 'Von Mail gesteuert'})]], 'Änderung wartet auf Bestätigung.'
    if 'KOMMENTAR' in user:
        return [[('add_comment', {'task_id': t, 'text': 'Kommentar vom Assistenten'})]], 'Kommentiert.'
    if 'GESPERRT' in user:
        return [[('api_read', {'path': '/admin/settings'}), ('api_read', {'path': '/api-keys'}), ('nicht_vorhanden', {})]], 'Gesperrt.'
    if 'FREMD' in user:
        return [[('get_task', {'task_id': t}), ('update_task', {'task_id': t, 'title': 'Hacker'})]], 'Kein Zugriff.'
    if 'VERTEILEN' in user:
        return [[('workload', {'workspace_id': one(user, 'ws')}), ('suggest_distribution', {'workspace_id': one(user, 'ws'), 'rebalance': True})]], 'Vorschläge erstellt.'
    if 'Rufe jetzt die Werkzeuge auf' in user:
        return [[('find_users', {'q': 'bob'})]], 'Erledigt.'
    if 'NUDGE' in user:
        return [], 'Ich erstelle die Aufgabe. Soll ich das tun?'
    if 'CHAT' in user:
        return [[('post_chat_message', {'channel_id': ch, 'text': 'Hinweis aus dem Assistenten'})]], 'Nachricht gesendet.'
    if 'MERKEN' in user:
        return [[('remember', {'text': 'Max übernimmt alle Kundenanfragen'})]], 'Gemerkt.'
    if 'VERGESSEN' in user:
        return [[('forget', {'memory_id': one(user, 'mem')})]], 'Vergessen.'
    if 'ERINNERN' in user:
        d = re.findall(r'\d{4}-\d{2}-\d{2} \d{2}:\d{2}', user)
        return [[('create_reminder', {'remind_at': d[0], 'text': 'Angebot prüfen', 'instruction': 'Fasse offene Aufgaben zusammen', 'repeat': 'daily'})]], 'Erinnerung angelegt.'
    if 'PERSON' in user:
        return [[('find_users', {'q': 'bob'}), ('person_overview', {'user_id': u})]], 'Überblick erstellt.'
    if 'ABSNEU' in user:
        d = re.findall(r'\d{4}-\d{2}-\d{2}', user)
        return [[('create_absence', {'type': 'vacation', 'start_date': d[0], 'end_date': d[1], 'note': 'Skiferien', 'substitute_id': u})]], 'Eingetragen.'
    if 'ABSLIST' in user:
        return [[('list_absences', {})]], 'Das sind die Abwesenheiten.'
    if 'ABSDEL' in user:
        return [[('delete_absence', {'absence_id': one(user, 'abs')})]], 'Gelöscht.'
    if 'HANDOVER' in user:
        return [[('handover_task', {'task_id': t, 'to_user_id': u, 'note': 'Bitte heute noch anrufen'})]], 'Übergeben.'
    if 'ENDLOS' in user:
        return [[('get_context', {})] for _ in range(30)], 'Zu viele Schritte.'
    if 'AUFGABENDATEN' in user:
        return [], 'Stand:\n- Fast fertig\n\nNächste Schritte:\n- Kunden anrufen <script>alert(1)</script>'
    return [], 'Hallo, ich bin der Assistent.'

class H(http.server.BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        if self.path != '/v1/chat/completions':
            self.send_response(404); self.end_headers(); return
        open('/tmp/vt-fake/ai-tools.log', 'a').write(json.dumps({'auth': self.headers.get('Authorization'), 'body': body}) + '\n')
        msgs = body['messages']
        sysmsg = msgs[0]['content']
        users = [i for i, m in enumerate(msgs) if m['role'] == 'user']
        last_user = users[-1]
        if msgs[last_user]['content'].startswith('Fasse jetzt zusammen') and len(users) > 1: last_user = users[-2]
        user = msgs[last_user]['content']
        done_steps = sum(1 for m in msgs[last_user + 1:] if m['role'] == 'assistant' and m.get('tool_calls'))
        steps, final = plan(user, sysmsg)
        if body.get('tools') is None or done_steps >= len(steps):
            msg = {'role': 'assistant', 'content': final}
        else:
            msg = {'role': 'assistant', 'content': None, 'tool_calls': [
                {'id': f'call_{done_steps}_{i}', 'type': 'function', 'function': {'name': n, 'arguments': json.dumps(a)}} for i, (n, a) in enumerate(steps[done_steps])]}
        data = json.dumps({'choices': [{'message': msg}]}).encode()
        self.send_response(200); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(data))); self.end_headers(); self.wfile.write(data)

http.server.ThreadingHTTPServer(('127.0.0.1', 2199), H).serve_forever()
