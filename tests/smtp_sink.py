#!/usr/bin/env python3
"""Minimaler SMTP-Empfänger für Tests: speichert jede Mail als Datei in /tmp/vt-mails."""
import socketserver, os, time, sys
OUT = '/tmp/vt-mails'; os.makedirs(OUT, exist_ok=True)
class H(socketserver.StreamRequestHandler):
    def handle(self):
        w = lambda s: self.wfile.write((s + '\r\n').encode())
        w('220 sink ready'); data = []; indata = False; rcpt = ''; auth = 0
        while True:
            line = self.rfile.readline()
            if not line: break
            t = line.decode('utf-8', 'replace')
            if indata:
                if t.strip() == '.':
                    indata = False
                    fn = f"{OUT}/{int(time.time()*1000)}-{rcpt.replace('<','').replace('>','')}.eml"
                    open(fn, 'w').write(''.join(data)); data = []; w('250 queued'); continue
                data.append(t[1:] if t.startswith('..') else t); continue
            c = t.strip().upper()
            if auth > 0:
                auth -= 1
                w('334 UGFzc3dvcmQ6' if auth == 1 else '235 ok'); continue
            if c.startswith('EHLO') or c.startswith('HELO'): w('250-sink'); w('250 AUTH LOGIN')
            elif c.startswith('AUTH LOGIN'): auth = 2; w('334 VXNlcm5hbWU6')
            elif c.startswith('MAIL'): w('250 ok')
            elif c.startswith('RCPT'): rcpt = t.split(':',1)[1].strip(); w('250 ok')
            elif c == 'DATA': indata = True; w('354 go')
            elif c == 'QUIT': w('221 bye'); break
            else: w('250 ok')
class S(socketserver.ThreadingTCPServer): allow_reuse_address = True
S(('127.0.0.1', int(sys.argv[1]) if len(sys.argv) > 1 else 2525), H).serve_forever()
