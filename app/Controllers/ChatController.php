<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, Html, HttpError, Request, Security};
use VT\Services\{Access, Activity, AssistantService, Notifier, TaskService};

final class ChatController
{
    public const REACTIONS = ['like', 'heart', 'party', 'check', 'laugh', 'eyes'];
    private const MAX_LEN = 4000;

    public static function globalChannelId(): int
    {
        $id = DB::val("SELECT id FROM vt_channels WHERE type='global' LIMIT 1");
        return $id ? (int)$id : DB::insert('vt_channels', ['type' => 'global']);
    }

    public static function channels(Request $r): array
    {
        $uid = Auth::id();
        $g = self::globalChannelId();
        $ws = Access::workspaceIds($uid);
        $out = [];
        if (AssistantService::enabled()) {
            $ac = AssistantService::channelFor($uid);
            $out[] = ['id' => (int)$ac['id'], 'type' => 'assistant', 'name' => AssistantService::name(), 'workspace_id' => null, 'project_id' => null, 'icon' => 'bx-bot'];
        }
        $out[] = ['id' => $g, 'type' => 'global', 'name' => t('chat.global'), 'workspace_id' => null, 'project_id' => null, 'icon' => 'bx-globe'];
        if ($ws) {
            $in = DB::in($ws);
            foreach (DB::all("SELECT c.id,c.workspace_id,w.name,w.icon FROM vt_channels c JOIN vt_workspaces w ON w.id=c.workspace_id WHERE c.type='workspace' AND c.workspace_id IN ($in) AND w.archived=0 ORDER BY w.name", $ws) as $c) {
                $out[] = ['id' => (int)$c['id'], 'type' => 'workspace', 'name' => $c['name'], 'workspace_id' => (int)$c['workspace_id'], 'project_id' => null, 'icon' => $c['icon']];
            }
            foreach (DB::all("SELECT c.id,c.workspace_id,c.project_id,p.name,p.icon,w.name AS wname FROM vt_channels c JOIN vt_projects p ON p.id=c.project_id JOIN vt_workspaces w ON w.id=p.workspace_id WHERE c.type='project' AND c.workspace_id IN ($in) AND p.status<>'archived' ORDER BY w.name,p.name", $ws) as $c) {
                $out[] = ['id' => (int)$c['id'], 'type' => 'project', 'name' => $c['name'], 'workspace_name' => $c['wname'], 'workspace_id' => (int)$c['workspace_id'], 'project_id' => (int)$c['project_id'], 'icon' => $c['icon']];
            }
        }
        $ids = array_column($out, 'id');
        $unread = self::unreadMap($uid, $ids);
        foreach ($out as &$c) $c['unread'] = $unread[$c['id']] ?? 0;
        return $out;
    }

    private static function unreadMap(int $uid, array $ids): array
    {
        if (!$ids) return [];
        $rows = DB::all('SELECT m.channel_id, COUNT(*) n FROM vt_messages m LEFT JOIN vt_chat_reads r ON r.channel_id=m.channel_id AND r.user_id=?
            WHERE m.channel_id IN (' . DB::in($ids) . ') AND m.id > COALESCE(r.last_read_id,0) AND (m.user_id<>? OR m.user_id IS NULL) AND m.deleted_at IS NULL GROUP BY m.channel_id', [$uid, $uid, ...$ids]);
        return array_column($rows, 'n', 'channel_id');
    }

    public static function unread(Request $r): array
    {
        $uid = Auth::id();
        $ids = array_map('intval', array_column(self::channels($r), 'id'));
        $map = self::unreadMap($uid, $ids);
        return ['total' => array_sum(array_map('intval', $map)), 'channels' => array_map('intval', $map)];
    }

    // ---- Nachrichten

    public static function messages(Request $r, array $p): array
    {
        $uid = Auth::id();
        $ch = Access::channel($uid, (int)$p['id']);
        $limit = max(1, min(100, (int)$r->int('limit', 40)));
        $before = $r->int('before');
        $rows = DB::all('SELECT * FROM vt_messages WHERE channel_id=? AND parent_id IS NULL ' . ($before ? 'AND id<? ' : '') . 'ORDER BY id DESC LIMIT ' . ($limit + 1), $before ? [$ch['id'], $before] : [$ch['id']]);
        $more = count($rows) > $limit;
        $rows = array_reverse(array_slice($rows, 0, $limit));
        return [
            'messages' => self::shape($rows, $uid), 'has_more' => $more,
            'reads' => self::reads((int)$ch['id']), 'now' => now(), 'online_ids' => self::online($ch),
            'typing' => self::typingUsers((int)$ch["id"], $uid),
        ];
    }

    /** Long-Polling: wartet bis zu `wait` Sekunden auf Änderungen. */
    public static function poll(Request $r, array $p): array
    {
        $uid = Auth::id();
        $ch = Access::channel($uid, (int)$p['id']);
        $cid = (int)$ch['id'];
        $after = (int)$r->int('after', 0);
        $since = $r->str('since');
        $since = $since !== '' && strtotime($since) ? date('Y-m-d H:i:s', strtotime($since) - 2) : date('Y-m-d H:i:s', time() - 5);
        $wait = max(0, min(20, (int)$r->int('wait', 0)));
        $threadId = $r->int('thread');
        session_write_close(); // Sitzungssperre freigeben, damit parallele Anfragen nicht blockieren
        $deadline = microtime(true) + $wait;
        $nowTs = now();
        do {
            $changed = DB::val('SELECT 1 FROM vt_messages WHERE channel_id=? AND (id>? OR updated_at>=?) LIMIT 1', [$cid, $after, $since]);
            $typing = self::typingUsers($cid, $uid);
            if ($changed || ($wait > 0 && microtime(true) >= $deadline)) break;
            if ($wait === 0) break;
            usleep(900000);
        } while (microtime(true) < $deadline);
        $rows = DB::all('SELECT * FROM vt_messages WHERE channel_id=? AND (id>? OR updated_at>=?) ORDER BY id LIMIT 150', [$cid, $after, $since]);
        return [
            'messages' => self::shape($rows, $uid), 'reads' => self::reads($cid), 'now' => $nowTs, 'typing' => self::typingUsers($cid, $uid),
            'online_ids' => self::online($ch),
        ];
    }

    private static function shape(array $rows, int $uid): array
    {
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = DB::in($ids);
        $reactions = $atts = $replies = [];
        foreach (DB::all("SELECT message_id, reaction, user_id FROM vt_reactions WHERE message_id IN ($in)", $ids) as $x) $reactions[$x['message_id']][$x['reaction']][] = (int)$x['user_id'];
        foreach (DB::all("SELECT id,entity_id,filename,mime,size FROM vt_attachments WHERE entity='message' AND entity_id IN ($in)", $ids) as $x) {
            $atts[$x['entity_id']][] = ['id' => (int)$x['id'], 'filename' => $x['filename'], 'mime' => $x['mime'], 'size' => (int)$x['size'], 'image' => str_starts_with($x['mime'], 'image/')];
        }
        foreach (DB::all("SELECT parent_id, COUNT(*) n, MAX(created_at) last FROM vt_messages WHERE parent_id IN ($in) AND deleted_at IS NULL GROUP BY parent_id", $ids) as $x) $replies[$x['parent_id']] = [(int)$x['n'], $x['last']];
        // Aufgabenverweise #[id|Titel] auflösen (nur zugängliche Aufgaben)
        $taskIds = [];
        foreach ($rows as $r) {
            if ($r['deleted_at']) continue;
            if (preg_match_all('/#\[(\d+)\|/', $r['body'], $m)) foreach ($m[1] as $t) $taskIds[(int)$t] = true;
            if ($r['task_id']) $taskIds[(int)$r['task_id']] = true;
        }
        $aiActions = AssistantService::actionsForMessages($ids, $uid);
        $refs = [];
        if ($taskIds) {
            $ws = Access::workspaceIds($uid);
            if ($ws) foreach (DB::all('SELECT id,title,workspace_id,project_id,completed_at FROM vt_tasks WHERE id IN (' . DB::in(array_keys($taskIds)) . ') AND workspace_id IN (' . DB::in($ws) . ')', [...array_keys($taskIds), ...$ws]) as $t) {
                $refs[(int)$t['id']] = ['id' => (int)$t['id'], 'title' => $t['title'], 'workspace_id' => (int)$t['workspace_id'], 'project_id' => (int)$t['project_id'], 'done' => (bool)$t['completed_at']];
            }
        }
        return array_map(function ($r) use ($reactions, $atts, $replies, $refs, $aiActions) {
            $id = (int)$r['id'];
            $deleted = (bool)$r['deleted_at'];
            return [
                'id' => $id, 'channel_id' => (int)$r['channel_id'], 'user_id' => $r['user_id'] !== null ? (int)$r['user_id'] : null,
                'parent_id' => $r['parent_id'] !== null ? (int)$r['parent_id'] : null,
                'body' => $deleted ? '' : $r['body'], 'deleted' => $deleted, 'edited' => (bool)$r['edited_at'],
                'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
                'reply_count' => $replies[$id][0] ?? 0, 'last_reply_at' => $replies[$id][1] ?? null,
                'reactions' => $deleted ? [] : array_map(fn($k, $u) => ['key' => $k, 'users' => $u], array_keys($reactions[$id] ?? []), array_values($reactions[$id] ?? [])),
                'attachments' => $deleted ? [] : ($atts[$id] ?? []),
                'ai_actions' => $aiActions[$id] ?? [],
                'task' => !$deleted && $r['task_id'] ? ($refs[(int)$r['task_id']] ?? null) : null,
                'task_refs' => $deleted ? new \stdClass() : (object)array_filter($refs, fn($k) => str_contains($r['body'], "#[$k|"), ARRAY_FILTER_USE_KEY),
            ];
        }, $rows);
    }

    private static function reads(int $cid): array
    {
        return array_column(DB::all('SELECT user_id, last_read_id FROM vt_chat_reads WHERE channel_id=?', [$cid]), 'last_read_id', 'user_id');
    }

    private static function typingUsers(int $cid, int $uid): array
    {
        return DB::all('SELECT u.id, u.name FROM vt_chat_reads r JOIN vt_users u ON u.id=r.user_id WHERE r.channel_id=? AND r.user_id<>? AND r.typing_until > ?', [$cid, $uid, now()]);
    }

    private static function online(array $ch): array
    {
        $since = date('Y-m-d H:i:s', time() - 120);
        if ($ch['type'] === 'assistant') return [AssistantService::userId()];
        if ($ch['type'] === 'global') return array_map('intval', DB::col('SELECT id FROM vt_users WHERE active=1 AND last_seen > ?', [$since]));
        return array_map('intval', DB::col('SELECT u.id FROM vt_users u JOIN vt_workspace_members m ON m.user_id=u.id WHERE m.workspace_id=? AND u.active=1 AND u.last_seen > ?', [$ch['workspace_id'], $since]));
    }

    public static function thread(Request $r, array $p): array
    {
        $uid = Auth::id();
        $root = self::message((int)$p['id']);
        $ch = Access::channel($uid, (int)$root['channel_id']);
        $rows = DB::all('SELECT * FROM vt_messages WHERE id=? OR parent_id=? ORDER BY id', [$root['id'], $root['id']]);
        return ['messages' => self::shape($rows, $uid), 'reads' => self::reads((int)$ch['id'])];
    }

    private static function message(int $id): array
    {
        $m = DB::one('SELECT * FROM vt_messages WHERE id=?', [$id]);
        if (!$m) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $m;
    }

    public static function send(Request $r, array $p): array
    {
        $uid = Auth::id();
        $ch = Access::channel($uid, (int)$p['id']);
        if (!Security::hit("chat:$uid", 60, 60)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $body = trim(str_replace("\r\n", "\n", $r->str('body')));
        $files = !empty($r->files['files']) ? TaskController::normalizeFiles($r->files['files']) : [];
        $files = array_filter($files, fn($f) => ($f['error'] ?? 0) !== UPLOAD_ERR_NO_FILE);
        if ($body === '' && !$files) throw new HttpError(422, t('err.message_empty'), 'validation');
        if ($ch['type'] === 'assistant' && $files) throw new HttpError(422, t('ai.no_files'), 'validation');
        if (mb_strlen($body) > self::MAX_LEN) throw new HttpError(422, t('err.message_long', ['max' => self::MAX_LEN]), 'validation');
        $parent = null;
        if ($r->int('parent_id')) {
            $parent = self::message((int)$r->int('parent_id'));
            if ((int)$parent['channel_id'] !== (int)$ch['id'] || $parent['parent_id'] !== null) throw new HttpError(422, t('err.invalid'), 'validation');
        }
        $id = DB::tx(function () use ($uid, $ch, $body, $parent, $files) {
            $id = DB::insert('vt_messages', ['channel_id' => $ch['id'], 'user_id' => $uid, 'parent_id' => $parent['id'] ?? null, 'body' => $body]);
            foreach ($files as $f) {
                $s = Security::storeUpload($f);
                DB::insert('vt_attachments', ['workspace_id' => $ch['workspace_id'], 'entity' => 'message', 'entity_id' => $id, 'user_id' => $uid] + $s);
            }
            DB::exec('UPDATE vt_chat_reads SET typing_until=NULL WHERE channel_id=? AND user_id=?', [$ch['id'], $uid]);
            return $id;
        });
        self::markReadTo((int)$ch['id'], $uid, $id);
        self::notifyMessage($ch, $parent, $body, $uid, $id);
        $job = AssistantService::onMessage($ch, $id, $uid, $body);
        $out = self::shape([self::message($id)], $uid)[0];
        if ($job) $out['ai_job'] = $job;
        return $out;
    }

    public static function link(array $ch): string
    {
        return match ($ch['type']) {
            'global' => '/chat',
            'workspace' => '/w/' . $ch['workspace_id'] . '/chat',
            'assistant' => '/assistant',
            default => '/w/' . $ch['workspace_id'] . '/p/' . $ch['project_id'] . '?tab=chat',
        };
    }

    private static function notifyMessage(array $ch, ?array $parent, string $body, int $uid, int $mid): void
    {
        if ($ch['type'] === 'assistant') return;
        $aid = AssistantService::userId();
        $me = Auth::user()['name'];
        $where = match ($ch['type']) {
            'global' => t('chat.global'),
            'workspace' => (string)DB::val('SELECT name FROM vt_workspaces WHERE id=?', [$ch['workspace_id']]),
            default => (string)DB::val('SELECT name FROM vt_projects WHERE id=?', [$ch['project_id']]),
        };
        $mentioned = [];
        if (preg_match_all('/@\[(\d+)\|/', $body, $m)) {
            foreach (array_unique(array_map('intval', $m[1])) as $mu) {
                $ok = $ch['type'] === 'global' ? (bool)DB::val('SELECT 1 FROM vt_users WHERE id=? AND active=1', [$mu]) : Access::isMember((int)$ch['workspace_id'], $mu);
                if ($ok && $mu !== $aid) $mentioned[] = $mu;
            }
        }
        $plain = self::plain($body);
        foreach ($mentioned as $mu) Notifier::notify($mu, 'mention', t('notif.chat_mention', ['who' => $me, 'where' => $where]), $plain, self::link($ch), $uid, "chatm:$mid:$mu");
        if ($parent && $parent['user_id'] && (int)$parent['user_id'] !== $aid && !in_array((int)$parent['user_id'], $mentioned, true)) {
            Notifier::notify((int)$parent['user_id'], 'chat_reply', t('notif.chat_reply', ['who' => $me, 'where' => $where]), $plain, self::link($ch), $uid, "chatr:$mid");
        }
    }

    public static function plain(string $body): string
    {
        $b = preg_replace('/@\[\d+\|([^\]]*)\]/u', '@$1', $body) ?? $body;
        $b = preg_replace('/#\[\d+\|([^\]]*)\]/u', '#$1', $b) ?? $b;
        return mb_substr($b, 0, 200);
    }

    public static function edit(Request $r, array $p): array
    {
        $uid = Auth::id();
        $m = self::message((int)$p['id']);
        Access::channel($uid, (int)$m['channel_id']);
        if ((int)$m['user_id'] !== $uid || $m['deleted_at']) throw new HttpError(403, t('err.forbidden'), 'forbidden');
        $body = trim($r->str('body'));
        if ($body === '' || mb_strlen($body) > self::MAX_LEN) throw new HttpError(422, t('err.message_empty'), 'validation');
        DB::update('vt_messages', ['body' => $body, 'edited_at' => now(), 'updated_at' => now()], 'id=?', [$m['id']]);
        return self::shape([self::message((int)$m['id'])], $uid)[0];
    }

    public static function delete(Request $r, array $p): array
    {
        $uid = Auth::id();
        $m = self::message((int)$p['id']);
        Access::channel($uid, (int)$m['channel_id']);
        if ((int)$m['user_id'] !== $uid && !(int)Auth::user()['is_admin']) throw new HttpError(403, t('err.forbidden'), 'forbidden');
        foreach (DB::all("SELECT id,stored_name FROM vt_attachments WHERE entity='message' AND entity_id=?", [$m['id']]) as $a) {
            @unlink(APP_ROOT . '/storage/uploads/' . $a['stored_name']);
            DB::exec('DELETE FROM vt_attachments WHERE id=?', [$a['id']]);
        }
        DB::update('vt_messages', ['deleted_at' => now(), 'updated_at' => now()], 'id=?', [$m['id']]);
        return ['ok' => true];
    }

    public static function react(Request $r, array $p): array
    {
        $uid = Auth::id();
        $m = self::message((int)$p['id']);
        Access::channel($uid, (int)$m['channel_id']);
        $key = $r->str('reaction');
        if (!in_array($key, self::REACTIONS, true) || $m['deleted_at']) throw new HttpError(422, t('err.invalid'), 'validation');
        $has = DB::val('SELECT 1 FROM vt_reactions WHERE message_id=? AND user_id=? AND reaction=?', [$m['id'], $uid, $key]);
        if ($has) DB::exec('DELETE FROM vt_reactions WHERE message_id=? AND user_id=? AND reaction=?', [$m['id'], $uid, $key]);
        else DB::insert('vt_reactions', ['message_id' => $m['id'], 'user_id' => $uid, 'reaction' => $key]);
        DB::update('vt_messages', ['updated_at' => now()], 'id=?', [$m['id']]);
        return self::shape([self::message((int)$m['id'])], $uid)[0];
    }

    public static function typing(Request $r, array $p): array
    {
        $uid = Auth::id();
        $ch = Access::channel($uid, (int)$p['id']);
        DB::q('INSERT INTO vt_chat_reads (channel_id,user_id,last_read_id,typing_until) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE typing_until=VALUES(typing_until)', [$ch['id'], $uid, date('Y-m-d H:i:s', time() + 5)]);
        return ['ok' => true];
    }

    public static function markRead(Request $r, array $p): array
    {
        $uid = Auth::id();
        $ch = Access::channel($uid, (int)$p['id']);
        $upTo = $r->int('up_to') ?: (int)DB::val('SELECT COALESCE(MAX(id),0) FROM vt_messages WHERE channel_id=?', [$ch['id']]);
        self::markReadTo((int)$ch['id'], $uid, $upTo);
        return ['ok' => true];
    }

    private static function markReadTo(int $cid, int $uid, int $mid): void
    {
        DB::q('INSERT INTO vt_chat_reads (channel_id,user_id,last_read_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_read_id=GREATEST(last_read_id,VALUES(last_read_id))', [$cid, $uid, $mid]);
    }

    public static function search(Request $r, array $p): array
    {
        $uid = Auth::id();
        $ch = Access::channel($uid, (int)$p['id']);
        $q = trim($r->str('q'));
        if (mb_strlen($q) < 2) return [];
        $rows = DB::all('SELECT * FROM vt_messages WHERE channel_id=? AND deleted_at IS NULL AND body LIKE ? ORDER BY id DESC LIMIT 30', [$ch['id'], '%' . addcslashes($q, '%_\\') . '%']);
        return self::shape($rows, $uid);
    }

    /** Erstellt aus einer Nachricht direkt eine Aufgabe. */
    public static function toTask(Request $r, array $p): array
    {
        $uid = Auth::id();
        $m = self::message((int)$p['id']);
        $ch = Access::channel($uid, (int)$m['channel_id']);
        if ($m['deleted_at']) throw new HttpError(422, t('err.invalid'), 'validation');
        $pid = $r->int('project_id') ?? ($ch['type'] === 'project' ? (int)$ch['project_id'] : null);
        if (!$pid) throw new HttpError(422, t('err.project_required'), 'validation');
        $proj = Access::project($uid, $pid);
        if (!in_array($ch['type'], ['global', 'assistant'], true) && (int)$proj['workspace_id'] !== (int)$ch['workspace_id']) throw new HttpError(422, t('err.invalid'), 'validation');
        $plain = trim(self::plain($m['body']));
        $title = trim($r->str('title')) ?: mb_substr(strtok($plain, "\n") ?: t('chat.task_from_message'), 0, 120);
        $author = DB::val('SELECT name FROM vt_users WHERE id=?', [$m['user_id']]);
        $desc = '<p>' . nl2br(e($m['body'] ? preg_replace('/(@|#)\[\d+\|([^\]]*)\]/u', '$1$2', $m['body']) : '')) . '</p><p><em>' . e(t('chat.from_chat', ['who' => (string)$author])) . '</em></p>';
        $tid = TaskService::create($proj, $uid, ['title' => $title, 'description' => $desc, 'assignee_id' => $r->int('assignee_id')]);
        DB::update('vt_messages', ['task_id' => $tid, 'updated_at' => now()], 'id=?', [$m['id']]);
        return ['task_id' => $tid, 'workspace_id' => (int)$proj['workspace_id'], 'project_id' => $pid];
    }

    public static function profile(Request $r, array $p): array
    {
        $u = DB::one('SELECT id,name,email,job_title,color,avatar,last_seen,created_at FROM vt_users WHERE id=? AND active=1', [(int)$p['id']]);
        if (!$u) throw new HttpError(404, t('err.not_found'), 'not_found');
        $shared = DB::all('SELECT w.id,w.name FROM vt_workspaces w JOIN vt_workspace_members a ON a.workspace_id=w.id AND a.user_id=? JOIN vt_workspace_members b ON b.workspace_id=w.id AND b.user_id=?', [Auth::id(), $u['id']]);
        return ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'job_title' => $u['job_title'], 'color' => $u['color'],
            'avatar' => $u['avatar'] ? url('avatar/' . $u['id']) : null, 'online' => $u['last_seen'] && strtotime($u['last_seen']) > time() - 120,
            'last_seen' => $u['last_seen'], 'shared_workspaces' => $shared, 'member_since' => $u['created_at']];
    }
}
