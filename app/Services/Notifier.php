<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{Branding, Config, DB, Mailer};

final class Notifier
{
    public static function notify(int $userId, string $type, string $title, ?string $body = null, ?string $url = null, ?int $actorId = null, ?string $dedupe = null): void
    {
        if ($actorId !== null && $actorId === $userId) return;
        $prefs = self::prefs($userId);
        if (isset($prefs['mute'][$type]) && $prefs['mute'][$type]) return;
        try {
            DB::q('INSERT IGNORE INTO vt_notifications (user_id,type,title,body,url,actor_id,dedupe) VALUES (?,?,?,?,?,?,?)', [
                $userId, $type, mb_substr($title, 0, 255), $body !== null ? mb_substr($body, 0, 500) : null, $url, $actorId, $dedupe,
            ]);
        } catch (\Throwable) {
        }
    }

    public static function notifyMany(array $userIds, string $type, string $title, ?string $body, ?string $url, ?int $actorId, ?string $dedupe = null): void
    {
        foreach (array_unique($userIds) as $uid) self::notify((int)$uid, $type, $title, $body, $url, $actorId, $dedupe);
    }

    public static function prefs(int $uid): array
    {
        $raw = DB::val('SELECT prefs FROM vt_users WHERE id=?', [$uid]);
        $p = $raw ? json_decode((string)$raw, true) : [];
        return is_array($p) ? $p : [];
    }

    /** Wartezeit, bis Benachrichtigungen per Mail gesammelt versendet werden (in der Zwischenzeit Gelesenes entfällt). */
    public const MAIL_DELAY = 600;
    /** Ruhezeit: nachts gehen keine Benachrichtigungs-Mails raus, sie warten bis zum Morgen. */
    public const QUIET_FROM = 21;
    public const QUIET_TO = 7;
    public const MODES = ['bundle', 'daily'];

    public static function emailMode(array $prefs): string
    {
        $m = $prefs['email_mode'] ?? 'bundle';
        return is_string($m) && in_array($m, self::MODES, true) ? $m : 'bundle';
    }

    public static function isQuiet(int $now): bool
    {
        $h = (int)date('G', $now);
        return $h >= self::QUIET_FROM || $h < self::QUIET_TO;
    }

    /**
     * Sendet ausstehende E-Mail-Benachrichtigungen (Cron / Lazy-Cron): höchstens EINE Mail je Person und Lauf.
     * Bereits gelesene Hinweise werden nie gemailt, nachts wird nichts gesendet, und neue Hinweise warten kurz,
     * damit mehrere zu einer Mail zusammenfallen («daily»: eine Zusammenfassung pro Morgen).
     */
    public static function sendPendingEmails(int $limit = 400, ?int $now = null): int
    {
        if (!Mailer::configured()) return 0;
        $now ??= time();
        $rows = DB::all('SELECT n.*, u.email, u.name AS uname FROM vt_notifications n JOIN vt_users u ON u.id=n.user_id
                         WHERE n.emailed=0 AND n.created_at > ? AND u.active=1 ORDER BY n.id LIMIT ' . (int)$limit, [date('Y-m-d H:i:s', $now - 2 * 86400)]);
        $byUser = [];
        foreach ($rows as $n) $byUser[(int)$n['user_id']][] = $n;
        $quiet = self::isQuiet($now);
        $sent = 0;
        foreach ($byUser as $uid => $list) {
            $prefs = self::prefs($uid);
            $off = isset($prefs['email']) && !$prefs['email'];
            $mode = self::emailMode($prefs);
            // Gelesene (oder bei ausgeschalteten Mails alle) sind erledigt und werden nicht gesendet.
            $todo = [];
            foreach ($list as $n) {
                if ($off || $n['read_at'] !== null) DB::exec('UPDATE vt_notifications SET emailed=1 WHERE id=?', [$n['id']]);
                else $todo[] = $n;
            }
            if (!$todo || $quiet) continue;
            if ($mode === 'daily') {
                $cut = strtotime(date('Y-m-d', $now) . ' ' . sprintf('%02d:00:00', self::QUIET_TO));
                if ($cut > $now) $cut -= 86400;
                $ready = array_values(array_filter($todo, fn($n) => strtotime((string)$n['created_at']) < $cut));
                if (!$ready) continue;
                $send = $ready;
            } else {
                if (strtotime((string)$todo[0]['created_at']) > $now - self::MAIL_DELAY) continue; // noch sammeln
                $send = $todo;
            }
            $sent += self::sendBundle($send);
        }
        return $sent;
    }

    /** Eine Mail für alle übergebenen (ungelesenen) Hinweise einer Person; Entwürfe gehen in ihre eigene Zusammenfassung. */
    private static function sendBundle(array $list): int
    {
        $ids = array_map(fn($n) => (int)$n['id'], $list);
        DB::exec('UPDATE vt_notifications SET emailed=1 WHERE id IN (' . implode(',', $ids) . ')');
        $uid = (int)$list[0]['user_id']; $to = (string)$list[0]['email']; $name = (string)$list[0]['uname'];
        $draftMails = $items = [];
        foreach ($list as $n) {
            if ($n['type'] === 'draft' && preg_match('/^draft:(\d+)$/', (string)$n['dedupe'], $m)) { $draftMails[] = (int)$m[1]; continue; }
            $items[] = ['title' => (string)$n['title'], 'body' => (string)($n['body'] ?? ''), 'link' => $n['url'] ? abs_url(ltrim((string)$n['url'], '/')) : abs_url('')];
        }
        $sent = 0;
        if ($items) {
            $total = count($items);
            $subject = $total === 1 ? $items[0]['title'] : t('mail.bundle_subject', ['n' => $total]);
            $ok = Mailer::sendTemplate($to, $subject, 'notifications', [
                'name' => $name, 'items' => array_slice($items, 0, 12), 'more' => max(0, $total - 12), 'total' => $total, 'link' => abs_url(''),
            ]);
            if ($ok) $sent++;
        }
        if ($draftMails && self::sendDraftDigest($uid, $to, array_unique($draftMails))) $sent++;
        return $sent;
    }

    /** Eine gebündelte Mail pro Benutzer mit allen neuen Aufgabenentwürfen (statt einer Mail je E-Mail). */
    private static function sendDraftDigest(int $uid, string $to, array $mailIds): bool
    {
        if (!$mailIds) return false;
        $in = implode(',', array_fill(0, count($mailIds), '?'));
        $rows = DB::all("SELECT d.*, m.from_addr, m.subject AS mail_subject, w.name AS ws_name, p.name AS pr_name
            FROM vt_task_drafts d JOIN vt_mail_messages m ON m.id=d.mail_id
            LEFT JOIN vt_workspaces w ON w.id=d.workspace_id LEFT JOIN vt_projects p ON p.id=d.project_id
            WHERE d.owner_id=? AND d.status='pending' AND d.mail_id IN ($in) ORDER BY d.id", array_merge([$uid], $mailIds));
        if (!$rows) return false;
        $total = count($rows);
        $items = [];
        foreach (array_slice($rows, 0, 8) as $r) {
            $desc = trim(preg_replace('/\s+/', ' ', (string)$r['description']) ?? '');
            $items[] = [
                'title' => (string)$r['title'],
                'description' => mb_strlen($desc) > 180 ? mb_substr($desc, 0, 177) . '…' : $desc,
                'prio' => t('mail.prio.' . max(0, min(4, (int)$r['priority']))),
                'due' => $r['due_date'] ? date('d.m.Y', strtotime((string)$r['due_date'])) : '',
                'where' => trim(($r['ws_name'] ?? '') . ($r['pr_name'] ? ' › ' . $r['pr_name'] : '')),
                'from' => (string)($r['from_addr'] ?? ''),
                'subject' => mb_substr((string)($r['mail_subject'] ?? ''), 0, 90),
            ];
        }
        $subject = $total === 1 ? t('mail.drafts_subject_one') : t('mail.drafts_subject_many', ['n' => $total]);
        return Mailer::sendTemplate($to, $subject, 'drafts', ['total' => $total, 'items' => $items, 'more' => $total - count($items), 'link' => abs_url('inbox')]);
    }

    /** Fälligkeitserinnerungen (heute fällig / überfällig), pro Aufgabe und Tag nur einmal. */
    public static function dueReminders(): int
    {
        $today = date('Y-m-d');
        $rows = DB::all('SELECT t.id,t.title,t.due_date,t.assignee_id,t.workspace_id,t.project_id FROM vt_tasks t
            LEFT JOIN vt_statuses s ON s.id=t.status_id
            WHERE t.due_date IS NOT NULL AND t.due_date <= ? AND t.completed_at IS NULL AND t.archived=0 AND t.assignee_id IS NOT NULL
              AND (s.kind IS NULL OR s.kind IN (\'open\',\'active\')) LIMIT 500', [$today]);
        $n = 0;
        foreach ($rows as $t) {
            $overdue = $t['due_date'] < $today;
            $type = $overdue ? 'overdue' : 'due_today';
            $title = $overdue ? t('notif.overdue', ['title' => $t['title']]) : t('notif.due_today', ['title' => $t['title']]);
            DB::q('INSERT IGNORE INTO vt_notifications (user_id,type,title,url,dedupe) VALUES (?,?,?,?,?)',
                [$t['assignee_id'], $type, mb_substr($title, 0, 255), '/w/' . $t['workspace_id'] . '/p/' . $t['project_id'] . '?task=' . $t['id'], "$type:{$t['id']}:$today"]);
            $n++;
        }
        return $n;
    }
}
