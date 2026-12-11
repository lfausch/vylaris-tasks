<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, Html, HttpError, Request, Security};
use VT\Services\{Access, Activity, Notifier, TaskService};

final class TaskController
{
    private static function filters(Request $r): array
    {
        $f = [];
        foreach (['q', 'status_id', 'assignee_id', 'priority', 'label_id', 'parent_id', 'open', 'due_before'] as $k) if ($r->input($k) !== null && $r->input($k) !== '') $f[$k] = $r->input($k);
        return $f;
    }

    public static function projectTasks(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        return TaskService::projectTasks((int)$proj['id'], Auth::id(), self::filters($r));
    }

    public static function workspaceTasks(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        return TaskService::workspaceTasks((int)$w['id'], Auth::id(), self::filters($r));
    }

    public static function mine(Request $r): array
    {
        return TaskService::myTasks(Auth::id(), self::filters($r));
    }

    public static function create(Request $r, array $p): array
    {
        $uid = Auth::id();
        $proj = Access::project($uid, (int)$p['id']);
        $id = TaskService::create($proj, $uid, $r->body);
        return TaskService::detail($id, $uid);
    }

    public static function show(Request $r, array $p): array
    {
        return TaskService::detail((int)$p['id'], Auth::id());
    }

    public static function update(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        TaskService::update($t, $uid, $r->body);
        if (array_key_exists('fields', $r->body) && is_array($r->body['fields'])) self::saveFields($t, $r->body['fields']);
        return TaskService::detail((int)$t['id'], $uid);
    }

    public static function delete(Request $r, array $p): array
    {
        $t = Access::task(Auth::id(), (int)$p['id']);
        TaskService::delete($t);
        return ['deleted' => true];
    }

    public static function move(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        TaskService::move($t, $uid, $r->body);
        return ['ok' => true];
    }

    /** Mehrere Aufgaben auf einmal ändern (Mehrfachauswahl). */
    public static function bulk(Request $r): array
    {
        $uid = Auth::id();
        $ids = array_map('intval', (array)$r->input('ids', []));
        $changes = array_intersect_key((array)$r->input('changes', []), array_flip(['status_id', 'assignee_id', 'priority', 'due_date', 'archived']));
        $n = 0;
        foreach (array_slice($ids, 0, 200) as $id) {
            try {
                $t = Access::task($uid, $id);
                if ($r->input('delete')) TaskService::delete($t);
                else TaskService::update($t, $uid, $changes);
                $n++;
            } catch (HttpError) {
            }
        }
        return ['updated' => $n];
    }

    public static function saveFields(array $task, array $values): void
    {
        $wid = (int)$task['workspace_id'];
        $fields = array_column(DB::all('SELECT id,type,options FROM vt_custom_fields WHERE workspace_id=?', [$wid]), null, 'id');
        foreach ($values as $fid => $val) {
            $f = $fields[(int)$fid] ?? null;
            if (!$f) continue;
            $v = is_scalar($val) || $val === null ? (string)$val : '';
            $v = match ($f['type']) {
                'number' => is_numeric($v) ? $v : '',
                'date' => valid_date($v) ?? '',
                'checkbox' => $v && $v !== '0' && $v !== 'false' ? '1' : '0',
                'select' => in_array($v, (array)json_decode((string)$f['options'], true), true) ? $v : '',
                'url' => preg_match('#^https?://#i', $v) ? mb_substr($v, 0, 500) : '',
                default => mb_substr($v, 0, 2000),
            };
            if ($v === '') DB::exec('DELETE FROM vt_task_field_values WHERE task_id=? AND field_id=?', [$task['id'], $fid]);
            else DB::q('INSERT INTO vt_task_field_values (task_id,field_id,value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$task['id'], $fid, $v]);
        }
    }

    // ---- Checklisten

    public static function checklistCreate(Request $r, array $p): array
    {
        $t = Access::task(Auth::id(), (int)$p['id']);
        $title = trim($r->str('title')) ?: t('task.checklist');
        $id = DB::insert('vt_checklists', ['task_id' => $t['id'], 'title' => mb_substr($title, 0, 160), 'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM vt_checklists WHERE task_id=?', [$t['id']])]);
        return ['id' => $id];
    }

    private static function checklist(int $id): array
    {
        $c = DB::one('SELECT * FROM vt_checklists WHERE id=?', [$id]);
        if (!$c) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::task(Auth::id(), (int)$c['task_id']);
        return $c;
    }

    public static function checklistUpdate(Request $r, array $p): array
    {
        $c = self::checklist((int)$p['id']);
        if (trim($r->str('title')) !== '') DB::update('vt_checklists', ['title' => mb_substr(trim($r->str('title')), 0, 160)], 'id=?', [$c['id']]);
        return ['ok' => true];
    }

    public static function checklistDelete(Request $r, array $p): array
    {
        $c = self::checklist((int)$p['id']);
        DB::exec('DELETE FROM vt_checklists WHERE id=?', [$c['id']]);
        return ['ok' => true];
    }

    public static function itemCreate(Request $r, array $p): array
    {
        $c = self::checklist((int)$p['id']);
        $text = trim($r->str('text'));
        if ($text === '') throw new HttpError(422, t('err.title_required'), 'validation');
        return ['id' => DB::insert('vt_checklist_items', ['checklist_id' => $c['id'], 'text' => mb_substr($text, 0, 255), 'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM vt_checklist_items WHERE checklist_id=?', [$c['id']])])];
    }

    private static function item(int $id): array
    {
        $i = DB::one('SELECT i.*, c.task_id FROM vt_checklist_items i JOIN vt_checklists c ON c.id=i.checklist_id WHERE i.id=?', [$id]);
        if (!$i) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::task(Auth::id(), (int)$i['task_id']);
        return $i;
    }

    public static function itemUpdate(Request $r, array $p): array
    {
        $i = self::item((int)$p['id']);
        $d = [];
        if ($r->input('text') !== null && trim($r->str('text')) !== '') $d['text'] = mb_substr(trim($r->str('text')), 0, 255);
        if ($r->input('done') !== null) $d['done'] = (int)(bool)$r->input('done');
        DB::update('vt_checklist_items', $d, 'id=?', [$i['id']]);
        return ['ok' => true];
    }

    public static function itemDelete(Request $r, array $p): array
    {
        $i = self::item((int)$p['id']);
        DB::exec('DELETE FROM vt_checklist_items WHERE id=?', [$i['id']]);
        return ['ok' => true];
    }

    // ---- Kommentare (Aufgabe und Projekt)

    private static function entity(array $p): string
    {
        return match ($p['entity'] ?? '') {
            'projects' => 'project',
            'tasks' => 'task',
            default => throw new HttpError(404, t('err.not_found'), 'not_found'),
        };
    }

    public static function comments(Request $r, array $p): array
    {
        $entity = self::entity($p);
        $this_ = $entity === 'project' ? Access::project(Auth::id(), (int)$p['id']) : Access::task(Auth::id(), (int)$p['id']);
        $rows = DB::all('SELECT c.id,c.user_id,c.body,c.created_at,c.edited_at,u.name AS user_name,u.color AS user_color FROM vt_comments c LEFT JOIN vt_users u ON u.id=c.user_id WHERE c.entity=? AND c.entity_id=? ORDER BY c.id', [$entity, $this_['id']]);
        return $rows;
    }

    /** Aufgabe an eine andere Person übergeben (mit Übergabebericht); mit preview=1 nur den Bericht berechnen. */
    public static function handover(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        $to = (int)$r->int('to_user_id');
        if (!$to) throw new HttpError(422, t('handover.pick'), 'validation');
        if (!Security::hit("handover:$uid", 30, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $ai = $r->input('use_ai') === null ? true : (bool)$r->input('use_ai');
        if ($r->input('preview')) {
            if (!Access::isMember((int)$t['workspace_id'], $to)) throw new HttpError(422, t('handover.not_member'), 'validation');
            return \VT\Services\HandoverService::preview($t, $uid, $to, $r->str('note'), $ai);
        }
        return \VT\Services\HandoverService::handover($t, $uid, $to, $r->str('note'), $ai, $r->input('with_subtasks') === null ? true : (bool)$r->input('with_subtasks'));
    }

    public static function commentCreate(Request $r, array $p): array
    {
        $uid = Auth::id();
        $entity = self::entity($p);
        $obj = $entity === 'project' ? Access::project($uid, (int)$p['id']) : Access::task($uid, (int)$p['id']);
        $body = Html::clean((string)$r->input('body'));
        if (Html::text($body, 5) === '') throw new HttpError(422, t('err.comment_empty'), 'validation');
        $wid = (int)$obj['workspace_id'];
        $id = DB::insert('vt_comments', ['workspace_id' => $wid, 'entity' => $entity, 'entity_id' => $obj['id'], 'user_id' => $uid, 'body' => $body]);
        $title = $entity === 'project' ? $obj['name'] : $obj['title'];
        $pid = $entity === 'project' ? (int)$obj['id'] : (int)$obj['project_id'];
        $link = "/w/$wid/p/$pid" . ($entity === 'task' ? "?task={$obj['id']}" : '');
        Activity::log($wid, $pid, $entity === 'task' ? (int)$obj['id'] : null, 'comment.created');
        self::notifyComment($obj, $entity, $body, $uid, $wid, $title, $link, $id);
        return ['id' => $id];
    }

    private static function notifyComment(array $obj, string $entity, string $body, int $uid, int $wid, string $title, string $link, int $cid): void
    {
        $mentioned = [];
        if (preg_match_all('/data-mention="(\d+)"/', $body, $m)) $mentioned = Access::membersOnly($wid, array_map('intval', $m[1]));
        foreach ($mentioned as $mu) Notifier::notify($mu, 'mention', t('notif.mention', ['who' => Auth::user()['name'], 'title' => $title]), Html::text($body, 140), $link, $uid, "mention:c$cid:$mu");
        $watch = [];
        if ($entity === 'task') $watch = array_filter([(int)($obj['assignee_id'] ?? 0), (int)($obj['created_by'] ?? 0), ...array_map('intval', DB::col('SELECT user_id FROM vt_task_participants WHERE task_id=?', [$obj['id']]))]);
        else $watch = array_map('intval', DB::col('SELECT user_id FROM vt_project_members WHERE project_id=?', [$obj['id']]));
        $watch = array_diff($watch, $mentioned);
        Notifier::notifyMany($watch, 'comment', t('notif.comment', ['who' => Auth::user()['name'], 'title' => $title]), Html::text($body, 140), $link, $uid);
    }

    public static function commentUpdate(Request $r, array $p): array
    {
        $c = DB::one('SELECT * FROM vt_comments WHERE id=?', [(int)$p['id']]);
        if (!$c) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$c['workspace_id']);
        if ((int)$c['user_id'] !== Auth::id()) throw new HttpError(403, t('err.forbidden'), 'forbidden');
        $body = Html::clean((string)$r->input('body'));
        if (Html::text($body, 5) === '') throw new HttpError(422, t('err.comment_empty'), 'validation');
        DB::update('vt_comments', ['body' => $body, 'edited_at' => now()], 'id=?', [$c['id']]);
        return ['ok' => true];
    }

    public static function commentDelete(Request $r, array $p): array
    {
        $c = DB::one('SELECT * FROM vt_comments WHERE id=?', [(int)$p['id']]);
        if (!$c) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$c['workspace_id']);
        if ((int)$c['user_id'] !== Auth::id() && !(int)Auth::user()['is_admin']) throw new HttpError(403, t('err.forbidden'), 'forbidden');
        DB::exec('DELETE FROM vt_comments WHERE id=?', [$c['id']]);
        return ['ok' => true];
    }

    // ---- Anhänge

    public static function attachmentCreate(Request $r, array $p): array
    {
        $uid = Auth::id();
        $entity = self::entity($p);
        $obj = $entity === 'project' ? Access::project($uid, (int)$p['id']) : Access::task($uid, (int)$p['id']);
        if (!Security::hit("upload:$uid", 60, 600)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $out = [];
        $files = $r->files['files'] ?? $r->files['file'] ?? null;
        if (!$files) throw new HttpError(422, t('err.upload_failed'), 'validation');
        foreach (self::normalizeFiles($files) as $f) {
            $s = Security::storeUpload($f);
            $id = DB::insert('vt_attachments', ['workspace_id' => $obj['workspace_id'], 'entity' => $entity, 'entity_id' => $obj['id'], 'user_id' => $uid] + $s);
            $out[] = ['id' => $id, 'filename' => $s['filename'], 'size' => $s['size'], 'mime' => $s['mime']];
        }
        Activity::log((int)$obj['workspace_id'], $entity === 'project' ? (int)$obj['id'] : (int)$obj['project_id'], $entity === 'task' ? (int)$obj['id'] : null, 'attachment.added', ['count' => count($out)]);
        return $out;
    }

    public static function normalizeFiles(array $f): array
    {
        if (!is_array($f['name'])) return [$f];
        $o = [];
        foreach ($f['name'] as $i => $n) $o[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        return $o;
    }

    public static function attachments(Request $r, array $p): array
    {
        $entity = self::entity($p);
        $obj = $entity === 'project' ? Access::project(Auth::id(), (int)$p['id']) : Access::task(Auth::id(), (int)$p['id']);
        return DB::all('SELECT id,filename,mime,size,created_at,user_id FROM vt_attachments WHERE entity=? AND entity_id=? ORDER BY id', [$entity, $obj['id']]);
    }

    public static function attachmentDelete(Request $r, array $p): array
    {
        $a = self::attachment((int)$p['id']);
        @unlink(APP_ROOT . '/storage/uploads/' . $a['stored_name']);
        DB::exec('DELETE FROM vt_attachments WHERE id=?', [$a['id']]);
        return ['ok' => true];
    }

    /** Lädt Anhangs-Metadaten und prüft Zugriff über den Workspace bzw. Chat-Kanal. */
    public static function attachment(int $id): array
    {
        $a = DB::one('SELECT * FROM vt_attachments WHERE id=?', [$id]);
        if (!$a) throw new HttpError(404, t('err.not_found'), 'not_found');
        if ($a['entity'] === 'message') {
            $cid = DB::val('SELECT channel_id FROM vt_messages WHERE id=?', [$a['entity_id']]);
            if (!$cid) throw new HttpError(404, t('err.not_found'), 'not_found');
            Access::channel(Auth::id(), (int)$cid);
        } else {
            Access::workspace(Auth::id(), (int)$a['workspace_id']);
        }
        return $a;
    }

    public static function download(Request $r, array $p): never
    {
        $a = self::attachment((int)$p['id']);
        $path = APP_ROOT . '/storage/uploads/' . $a['stored_name'];
        if (!is_file($path)) throw new HttpError(404, t('err.not_found'), 'not_found');
        $inline = str_starts_with($a['mime'], 'image/') && !empty($r->query['inline']);
        header('Content-Type: ' . ($inline ? $a['mime'] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($a['filename']));
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    // ---- Abhängigkeiten und Verknüpfungen

    public static function depAdd(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        $other = Access::task($uid, (int)$r->int('depends_on_id', 0));
        if ((int)$other['workspace_id'] !== (int)$t['workspace_id']) throw new HttpError(422, t('err.invalid'), 'validation');
        if ((int)$other['id'] === (int)$t['id'] || self::reaches((int)$other['id'], (int)$t['id'])) throw new HttpError(422, t('err.dep_cycle'), 'validation');
        DB::exec('INSERT IGNORE INTO vt_task_deps (task_id,depends_on_id) VALUES (?,?)', [$t['id'], $other['id']]);
        Activity::log((int)$t['workspace_id'], (int)$t['project_id'], (int)$t['id'], 'task.dependency', ['on' => $other['title']]);
        return ['ok' => true];
    }

    /** Prüft, ob $from über Abhängigkeiten $target erreicht (Zyklenschutz). */
    private static function reaches(int $from, int $target): bool
    {
        $seen = [];
        $stack = [$from];
        while ($stack) {
            $cur = array_pop($stack);
            if ($cur === $target) return true;
            if (isset($seen[$cur])) continue;
            $seen[$cur] = true;
            foreach (DB::col('SELECT depends_on_id FROM vt_task_deps WHERE task_id=?', [$cur]) as $n) $stack[] = (int)$n;
        }
        return false;
    }

    public static function depRemove(Request $r, array $p): array
    {
        $t = Access::task(Auth::id(), (int)$p['id']);
        DB::exec('DELETE FROM vt_task_deps WHERE task_id=? AND depends_on_id=?', [$t['id'], (int)$p['other']]);
        return ['ok' => true];
    }

    public static function linkAdd(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        $o = Access::task($uid, (int)$r->int('linked_id', 0));
        if ((int)$o['id'] === (int)$t['id'] || (int)$o['workspace_id'] !== (int)$t['workspace_id']) throw new HttpError(422, t('err.invalid'), 'validation');
        [$a, $b] = [min($t['id'], $o['id']), max($t['id'], $o['id'])];
        DB::exec('INSERT IGNORE INTO vt_task_links (task_id,linked_id) VALUES (?,?)', [$a, $b]);
        return ['ok' => true];
    }

    public static function linkRemove(Request $r, array $p): array
    {
        $t = Access::task(Auth::id(), (int)$p['id']);
        DB::exec('DELETE FROM vt_task_links WHERE (task_id=? AND linked_id=?) OR (task_id=? AND linked_id=?)', [$t['id'], (int)$p['other'], (int)$p['other'], $t['id']]);
        return ['ok' => true];
    }

    // ---- Zeiterfassung

    public static function timeStart(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        self::stopRunning($uid);
        $id = DB::insert('vt_time_entries', ['task_id' => $t['id'], 'user_id' => $uid, 'started_at' => now(), 'note' => mb_substr($r->str('note'), 0, 255) ?: null]);
        return ['id' => $id];
    }

    public static function timeStop(Request $r): array
    {
        return ['stopped' => self::stopRunning(Auth::id())];
    }

    private static function stopRunning(int $uid): int
    {
        $n = 0;
        foreach (DB::all('SELECT id,started_at FROM vt_time_entries WHERE user_id=? AND ended_at IS NULL', [$uid]) as $e) {
            $min = max(1, (int)ceil((time() - strtotime($e['started_at'])) / 60));
            DB::update('vt_time_entries', ['ended_at' => now(), 'minutes' => $min], 'id=?', [$e['id']]);
            $n++;
        }
        return $n;
    }

    public static function timeAdd(Request $r, array $p): array
    {
        $uid = Auth::id();
        $t = Access::task($uid, (int)$p['id']);
        $min = (int)$r->input('minutes', 0);
        if ($min < 1 || $min > 60 * 24 * 14) throw new HttpError(422, t('err.invalid'), 'validation');
        $end = time();
        $id = DB::insert('vt_time_entries', ['task_id' => $t['id'], 'user_id' => $uid, 'started_at' => date('Y-m-d H:i:s', $end - $min * 60), 'ended_at' => date('Y-m-d H:i:s', $end), 'minutes' => $min, 'note' => mb_substr($r->str('note'), 0, 255) ?: null]);
        return ['id' => $id];
    }

    public static function timeDelete(Request $r, array $p): array
    {
        $e = DB::one('SELECT * FROM vt_time_entries WHERE id=?', [(int)$p['id']]);
        if (!$e) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::task(Auth::id(), (int)$e['task_id']);
        if ((int)$e['user_id'] !== Auth::id()) throw new HttpError(403, t('err.forbidden'), 'forbidden');
        DB::exec('DELETE FROM vt_time_entries WHERE id=?', [$e['id']]);
        return ['ok' => true];
    }

    public static function runningTimer(Request $r): array
    {
        $e = DB::one('SELECT e.id,e.task_id,e.started_at,t.title FROM vt_time_entries e JOIN vt_tasks t ON t.id=e.task_id WHERE e.user_id=? AND e.ended_at IS NULL LIMIT 1', [Auth::id()]);
        return ['timer' => $e];
    }

    public static function activities(Request $r, array $p): array
    {
        $t = Access::task(Auth::id(), (int)$p['id']);
        $rows = DB::all('SELECT a.id,a.user_id,a.action,a.data,a.created_at,u.name AS user_name,u.color AS user_color FROM vt_activities a LEFT JOIN vt_users u ON u.id=a.user_id WHERE a.task_id=? ORDER BY a.id DESC LIMIT 50', [$t['id']]);
        return array_map(fn($a) => $a + ['data' => $a['data'] ? json_decode($a['data'], true) : null], $rows);
    }

    /** Aufgabensuche für Verknüpfungs-Dialoge und Chat. */
    public static function search(Request $r): array
    {
        $uid = Auth::id();
        $ws = Access::workspaceIds($uid);
        $q = trim($r->str('q'));
        if (!$ws) return [];
        $params = $ws;
        $sql = 'SELECT t.id,t.title,t.workspace_id,t.project_id,p.name AS project_name FROM vt_tasks t JOIN vt_projects p ON p.id=t.project_id WHERE t.workspace_id IN (' . DB::in($ws) . ')';
        if ($r->int('workspace_id') && in_array($r->int('workspace_id'), $ws, true)) {
            $sql .= ' AND t.workspace_id=?';
            $params[] = $r->int('workspace_id');
        }
        if ($q !== '') {
            $sql .= ' AND (t.title LIKE ?' . (ctype_digit(ltrim($q, '#')) ? ' OR t.id=?' : '') . ')';
            $params[] = '%' . addcslashes($q, '%_\\') . '%';
            if (ctype_digit(ltrim($q, '#'))) $params[] = (int)ltrim($q, '#');
        }
        return DB::all($sql . ' ORDER BY t.updated_at DESC LIMIT 12', $params);
    }
}
