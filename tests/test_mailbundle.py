#!/usr/bin/env python3
"""Mail-Benachrichtigungen: eine gebündelte Mail, Gelesenes entfällt, Ruhezeit, Tagesmodus, Abmeldung, Profil-Speicherung."""
import subprocess, sys, os, glob, email, json
from email import policy
sys.path.insert(0, os.path.dirname(__file__))
from lib import *
def sql(q): return subprocess.run(['mysql', '-N', '--default-character-set=utf8mb4', '-uvt', '-pvtpass', 'vt_dev', '-e', q], capture_output=True, text=True).stdout.strip()
n = 0
def ok(c, m):
    global n; n += 1
    if not c: print('FEHLER:', m); sys.exit(1)
    print('ok  ', m)
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
def run(ts):
    """Versand zu einem bestimmten Zeitpunkt (Unix-Zeit) auslösen; liefert (Anzahl, neue Mails)."""
    before = set(glob.glob('/tmp/vt-mails/*'))
    code = f"define('APP_ROOT','{ROOT}'); require APP_ROOT.'/app/bootstrap.php'; \\VT\\Core\\Config::load(); \\VT\\Core\\DB::connect((string)\\VT\\Core\\Config::get('db_host'), (string)\\VT\\Core\\Config::get('db_name'), (string)\\VT\\Core\\Config::get('db_user'), (string)\\VT\\Core\\Config::get('db_pass'), (int)\\VT\\Core\\Config::get('db_port', 3306)); echo \\VT\\Services\\Notifier::sendPendingEmails(400, {ts});"
    r = subprocess.run(['php', '-r', code], capture_output=True, text=True, cwd=ROOT)
    if not r.stdout.strip(): print("PHP:", r.stdout[-300:], r.stderr[-500:])
    cnt = int(r.stdout.strip() or -1)
    new = sorted(set(glob.glob('/tmp/vt-mails/*')) - before)
    return cnt, [email.message_from_file(open(f), policy=policy.default) for f in new]
def at(hhmm, day='2026-12-16'):
    import time; return int(time.mktime(time.strptime(f'{day} {hhmm}', '%Y-%m-%d %H:%M')))
def body(m): return m.get_body(preferencelist=('html',)).get_content()
def notif(uid, title, created, read=False, typ='task_assigned'):
    r = 'now()' if read else 'NULL'
    sql(f"insert into vt_notifications (user_id,type,title,body,url,created_at,read_at,emailed) values ({uid},'{typ}','{title}','Text zu {title}','/tasks/1','{created}',{r},0)")

sql("delete from vt_notifications where created_at >= '2026-12-16'; update vt_notifications set emailed=1; delete from vt_locks")
sql("update vt_users set prefs=json_remove(ifnull(prefs,'{}'),'$.email','$.email_mode') where id=1")
mail_uid = 1
# --- Bündeln: drei Hinweise -> eine Mail; Gelesenes entfällt
notif(1, 'Bündel Eins', '2026-12-16 10:00:00'); notif(1, 'Bündel Zwei', '2026-12-16 10:02:00'); notif(1, 'Bündel Gelesen', '2026-12-16 10:03:00', read=True); notif(1, 'Bündel Drei', '2026-12-16 10:05:00')
cnt, ms = run(at('10:06')); ok(cnt == 0 and not ms, 'Frische Hinweise warten noch (Sammelzeit läuft)')
cnt, ms = run(at('10:20')); ok(cnt == 1 and len(ms) == 1, 'Nach der Sammelzeit geht genau eine Mail raus')
h = body(ms[0]); subj = str(ms[0]['Subject'])
ok(subj == '3 neue Benachrichtigungen', 'Betreff nennt die Anzahl: ' + subj)
ok('Bündel Eins' in h and 'Bündel Zwei' in h and 'Bündel Drei' in h and 'Bündel Gelesen' not in h, 'Gelesene Hinweise stehen nicht drin')
ok(sql("select count(*) from vt_notifications where emailed=0 and user_id=1") == '0', 'Alle verarbeiteten Hinweise sind markiert (kein zweiter Versand)')
cnt, ms = run(at('10:40')); ok(cnt == 0 and not ms, 'Ein weiterer Lauf sendet nichts doppelt')

# --- Einzelner Hinweis: Betreff = Titel
notif(1, 'Einzelner Hinweis', '2026-12-16 11:00:00'); cnt, ms = run(at('11:15'))
ok(cnt == 1 and str(ms[0]['Subject']) == 'Einzelner Hinweis', 'Ein einzelner Hinweis behält seinen Titel als Betreff')

# --- Alles gelesen -> keine Mail
notif(1, 'Schon gelesen', '2026-12-16 12:00:00', read=True); cnt, ms = run(at('12:30')); ok(cnt == 0 and not ms, 'Hinweise, die schon gelesen wurden, lösen keine Mail aus')
ok(sql("select count(*) from vt_notifications where emailed=0 and user_id=1") == '0', 'und sind als erledigt markiert')

# --- Ruhezeit
notif(1, 'Nachtruhe', '2026-12-16 22:00:00')
cnt, ms = run(at('22:30')); ok(cnt == 0 and not ms, 'Nachts (21 bis 7 Uhr) kommt keine Mail')
cnt, ms = run(at('05:00', '2026-12-17')); ok(cnt == 0 and not ms, 'Auch frühmorgens noch nicht')
cnt, ms = run(at('07:15', '2026-12-17')); ok(cnt == 1 and 'Nachtruhe' in body(ms[0]), 'Am Morgen wird nachgeholt')

# --- Tagesmodus
sql("update vt_users set prefs=json_set(ifnull(prefs,'{}'),'$.email_mode','daily') where id=1")
notif(1, 'Tag Gestern A', '2026-12-17 15:00:00'); notif(1, 'Tag Gestern B', '2026-12-17 18:00:00'); notif(1, 'Tag Heute', '2026-12-18 07:30:00')
cnt, ms = run(at('12:00', '2026-12-17')); ok(cnt == 0 and not ms, 'Tagesmodus: tagsüber keine Einzelmails')
cnt, ms = run(at('08:00', '2026-12-18')); ok(cnt == 1 and len(ms) == 1, 'Tagesmodus: am nächsten Morgen genau eine Zusammenfassung')
h = body(ms[0]); ok('Tag Gestern A' in h and 'Tag Gestern B' in h and 'Tag Heute' not in h, 'Enthält die Hinweise bis zum Morgen, nicht die neueren')
cnt, ms = run(at('08:10', '2026-12-19')); ok(cnt == 1 and 'Tag Heute' in body(ms[0]), 'Der Rest folgt in der nächsten Zusammenfassung')
sql("update vt_users set prefs=json_remove(prefs,'$.email_mode') where id=1")

# --- Ausgeschaltet
sql("update vt_users set prefs=json_set(ifnull(prefs,'{}'),'$.email',false) where id=1")
notif(1, 'Abgemeldet', '2026-12-20 10:00:00'); cnt, ms = run(at('11:00', '2026-12-20'))
ok(cnt == 0 and not ms and sql("select emailed from vt_notifications where title='Abgemeldet'") == '1', 'Ausgeschaltete Mails: nichts gesendet, Hinweis erledigt')
sql("update vt_users set prefs=json_remove(prefs,'$.email') where id=1")

# --- Entwurfs-Zusammenfassung bleibt eigene Mail, Hinweise getrennt
mid = sql("select id from vt_mail_messages order by id desc limit 1")
if mid:
    sql(f"delete from vt_notifications where dedupe='draft:{mid}'; delete from vt_task_drafts where title like 'Bündel-Entwurf%'; insert into vt_task_drafts (mail_id,owner_id,title,priority) values ({mid},1,'Bündel-Entwurf',2)")
    sql(f"insert into vt_notifications (user_id,type,title,url,dedupe,created_at,emailed) values (1,'draft','x','/inbox','draft:{mid}','2026-12-21 09:00:00',0)")
    notif(1, 'Neben dem Entwurf', '2026-12-21 09:01:00')
    cnt, ms = run(at('09:30', '2026-12-21'))
    ok(cnt == 2 and len(ms) == 2, 'Entwurfs-Zusammenfassung und Hinweis-Mail sind zwei getrennte Mails')
    sql("delete from vt_task_drafts where title like 'Bündel-Entwurf%'")

# --- Profil: Modus speichern und validieren
a = Client(); consume(a, login(a, 'admin@example.test')); code, me = a.api('GET', '/me', expect=200); a.csrf = me['csrf']
code, r = a.api('PATCH', '/me', {'prefs': {'email_mode': 'daily'}}, expect=200); ok(r['prefs'].get('email_mode') == 'daily', 'Modus «täglich» lässt sich im Profil speichern')
code, r = a.api('PATCH', '/me', {'prefs': {'email_mode': 'sofort-alles'}}, expect=200); ok(r['prefs'].get('email_mode') == 'daily', 'Ungültiger Modus wird ignoriert')
code, r = a.api('PATCH', '/me', {'prefs': {'email_mode': 'bundle'}}, expect=200); ok(r['prefs'].get('email_mode') == 'bundle', 'Zurück auf gesammelt')
sql("update vt_notifications set emailed=1")
print(f'\nALLE {n} CHECKS BESTANDEN')
