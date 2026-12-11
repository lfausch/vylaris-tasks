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

    /** Sendet ausstehende E-Mail-Benachrichtigungen (Cron / Lazy-Cron). */
    public static function sendPendingEmails(int $limit = 40): int
    {
        if (!Mailer::configured()) return 0;
        $rows = DB::all('SELECT n.*, u.email, u.name AS uname FROM vt_notifications n JOIN vt_users u ON u.id=n.user_id
                         WHERE n.emailed=0 AND n.created_at > ? AND u.active=1 ORDER BY n.id LIMIT ' . (int)$limit, [date('Y-m-d H:i:s', time() - 2 * 86400)]);
        $sent = 0;
        foreach ($rows as $n) {
            $prefs = self::prefs((int)$n['user_id']);
            DB::exec('UPDATE vt_notifications SET emailed=1 WHERE id=?', [$n['id']]);
            if (isset($prefs['email']) && !$prefs['email']) continue;
            $ok = Mailer::sendTemplate($n['email'], $n['title'], 'notification', [
                'name' => $n['uname'], 'title' => $n['title'], 'body' => $n['body'], 'link' => $n['url'] ? abs_url(ltrim($n['url'], '/')) : abs_url(''),
            ]);
            if ($ok) $sent++;
        }
        return $sent;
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
