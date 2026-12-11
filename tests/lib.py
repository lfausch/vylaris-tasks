"""Hilfsfunktionen für die Integrationstests (gegen laufenden Server + SMTP-Sink)."""
import re, glob, os, time, json, requests

BASE = os.environ.get('VT_BASE', 'http://127.0.0.1:8081')
MAILS = '/tmp/vt-mails'

class Client:
    def __init__(self):
        self.s = requests.Session(); self.csrf = None
    def page(self, path, **kw):
        return self.s.get(BASE + path, **kw)
    def api(self, method, path, body=None, files=None, expect=None, headers=None):
        h = {'X-CSRF-Token': self.csrf or '', 'X-Requested-With': 'fetch', 'Accept': 'application/json'}
        if headers: h.update(headers)
        kw = {}
        if files is not None: kw['files'] = files; kw['data'] = body or {}
        elif body is not None: kw['json'] = body
        r = self.s.request(method, BASE + '/api/v1' + path, headers=h, **kw)
        if expect is not None and r.status_code != expect:
            raise AssertionError(f'{method} {path}: erwartet {expect}, erhalten {r.status_code}: {r.text[:300]}')
        try: j = r.json()
        except Exception: j = None
        return r.status_code, (j.get('data') if isinstance(j, dict) and 'data' in j else j)

def latest_mail(to, since=0, timeout=5):
    end = time.time() + timeout
    while time.time() < end:
        files = sorted(glob.glob(f'{MAILS}/*{to}*.eml'), key=os.path.getmtime)
        files = [f for f in files if os.path.getmtime(f) >= since]
        if files: return open(files[-1], encoding='utf-8', errors='replace').read()
        time.sleep(0.2)
    return None

def decode_mail(raw):
    import email, quopri
    m = email.message_from_string(raw)
    out = ''
    for part in m.walk():
        if part.get_content_type() in ('text/plain', 'text/html'):
            out += part.get_payload(decode=True).decode('utf-8', 'replace')
    return out

def login(c, email):
    since = time.time() - 1
    r = c.s.get(BASE + '/login'); tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
    r = c.s.post(BASE + '/login', data={'_csrf': tok, 'email': email})
    assert r.status_code == 200
    mail = latest_mail(email, since)
    assert mail, 'keine Login-Mail erhalten'
    link = re.search(r'(http://[^\s"<]+/auth/verify\?token=[A-Za-z0-9_\-]+)', decode_mail(mail)).group(1)
    return link

def consume(c, link):
    r = c.s.get(link)  # GET darf nicht verbrauchen
    tok = re.search(r'name="_csrf" value="([^"]+)"', r.text).group(1)
    t = re.search(r'name="token" value="([^"]+)"', r.text).group(1)
    r = c.s.post(BASE + '/auth/verify', data={'_csrf': tok, 'token': t}, allow_redirects=False)
    return r

def refresh_csrf(c):
    r = c.s.get(BASE + '/login', allow_redirects=True)
    m = re.search(r'name="_csrf" value="([^"]+)"', r.text)
    if m: c.csrf = m.group(1)
