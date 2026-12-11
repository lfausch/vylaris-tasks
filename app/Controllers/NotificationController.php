<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, Request};

final class NotificationController
{
    public static function index(Request $r): array
    {
        $uid = Auth::id();
        $limit = max(1, min(100, (int)$r->int('limit', 30)));
        $before = $r->int('before');
        $unreadOnly = (bool)$r->input('unread');
        $rows = DB::all('SELECT n.id,n.type,n.title,n.body,n.url,n.actor_id,n.read_at,n.created_at,u.name AS actor_name,u.color AS actor_color
            FROM vt_notifications n LEFT JOIN vt_users u ON u.id=n.actor_id WHERE n.user_id=? ' . ($before ? 'AND n.id<? ' : '') . ($unreadOnly ? 'AND n.read_at IS NULL ' : '') . 'ORDER BY n.id DESC LIMIT ' . $limit,
            $before ? [$uid, $before] : [$uid]);
        return $rows;
    }

    /** Leichtgewichtiger Zähler für die Kopfzeile (Notifications + ungelesene Chats). */
    public static function count(Request $r): array
    {
        $uid = Auth::id();
        session_write_close();
        $n = (int)DB::val('SELECT COUNT(*) FROM vt_notifications WHERE user_id=? AND read_at IS NULL', [$uid]);
        $chat = (int)ChatController::unread($r)['total'];
        $timer = DB::one('SELECT e.task_id,e.started_at,t.title FROM vt_time_entries e JOIN vt_tasks t ON t.id=e.task_id WHERE e.user_id=? AND e.ended_at IS NULL LIMIT 1', [$uid]);
        return ['notifications' => $n, 'chat' => $chat, 'timer' => $timer, 'now' => now()];
    }

    public static function read(Request $r): array
    {
        $uid = Auth::id();
        $ids = array_filter(array_map('intval', (array)$r->input('ids', [])));
        if ($ids) DB::exec('UPDATE vt_notifications SET read_at=? WHERE user_id=? AND read_at IS NULL AND id IN (' . DB::in($ids) . ')', [now(), $uid, ...$ids]);
        else DB::exec('UPDATE vt_notifications SET read_at=? WHERE user_id=? AND read_at IS NULL', [now(), $uid]);
        return ['ok' => true];
    }

    public static function readOne(Request $r, array $p): array
    {
        DB::exec('UPDATE vt_notifications SET read_at=? WHERE id=? AND user_id=? AND read_at IS NULL', [now(), (int)$p['id'], Auth::id()]);
        return ['ok' => true];
    }
}
