#!/usr/bin/env python3
"""Entwurfs-Benachrichtigung: mehrere Entwürfe werden zu EINER Mail gebündelt; bereits bearbeitete Entwürfe tauchen nicht auf."""
import subprocess, sys, os, time, glob, email
from email import policy
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
def sql(q): return subprocess.run(['mysql', '-N', '--default-character-set=utf8mb4', '-uvt', '-pvtpass', 'vt_dev', '-e', q], capture_output=True, text=True).stdout.strip()
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
mid = sql("select id from vt_mail_messages order by id desc limit 1")
ok(mid != '', 'Testmail vorhanden (zuerst test_ai.py ausführen)')
sql(f"delete from vt_task_drafts where mail_id={mid} and status='pending'; delete from vt_task_drafts where title like 'Digest-%'; delete from vt_notifications where dedupe like 'draft:%'; delete from vt_locks")
sql("update vt_notifications set emailed=1")  # Reste anderer Tests (z. B. frische Erwähnungen) dürfen die Sammelzeit nicht verschieben
sql(f"insert into vt_task_drafts (mail_id,owner_id,title,description,priority,due_date) values ({mid},1,'Digest-Eins','Ä Ö Ü ß',4,'2026-12-18'),({mid},1,'Digest-Zwei','',2,null)")
sql(f"insert into vt_task_drafts (mail_id,owner_id,title,priority,status) values ({mid},1,'Digest-Erledigt',2,'approved')")
sql(f"insert into vt_notifications (user_id,type,title,url,dedupe,created_at) values (1,'draft','x','/inbox','draft:{mid}',concat(curdate(),' 11:00:00'))")
key = sql("select value from vt_settings where `key`='cron_secret'")
before = set(glob.glob('/tmp/vt-mails/*'))
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))  # feste Uhrzeit (12 Uhr), damit Sammelzeit und Nachtruhe den Test nicht beeinflussen
php = f"define('APP_ROOT','{ROOT}'); require APP_ROOT.'/app/bootstrap.php'; \\VT\\Core\\Config::load(); \\VT\\Core\\DB::connect((string)\\VT\\Core\\Config::get('db_host'), (string)\\VT\\Core\\Config::get('db_name'), (string)\\VT\\Core\\Config::get('db_user'), (string)\\VT\\Core\\Config::get('db_pass'), (int)\\VT\\Core\\Config::get('db_port', 3306)); echo \\VT\\Services\\Notifier::sendPendingEmails(400, strtotime(date('Y-m-d') . ' 12:00:00'));"
out = subprocess.run(['php', '-r', php], capture_output=True, text=True, cwd=ROOT).stdout.strip()
ok(out == '1', 'genau eine gebündelte Mail gesendet')
new = sorted(set(glob.glob('/tmp/vt-mails/*')) - before); ok(len(new) == 1, 'eine neue Mail in der Senke')
m = email.message_from_file(open(new[0]), policy=policy.default)
html = m.get_body(preferencelist=('html',)).get_content()
ok(str(m['Subject']) == '2 neue Aufgabenentwürfe aus deinen E-Mails', 'Betreff nennt die Anzahl: ' + repr(str(m['Subject'])))
ok('Digest-Eins' in html and 'Digest-Zwei' in html and 'Digest-Erledigt' not in html, 'nur offene Entwürfe in der Mail')
ok('Dringend' in html and '18.12.2026' in html and 'Ä Ö Ü ß' in html, 'Priorität, Fälligkeit und Umlaute korrekt')
ok('Entwürfe prüfen' in html and '/inbox' in html, 'Schaltfläche führt zum Posteingang')
sql("delete from vt_task_drafts where title like 'Digest-%'")
print(f'\nALLE {n} CHECKS BESTANDEN')
