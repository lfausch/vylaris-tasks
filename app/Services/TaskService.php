<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{Auth, DB, Html, HttpError};

final class TaskService
{
    public const MAX_DEPTH = 8;

    /** Spalten für Listen (ohne Beschreibung, um Datenmenge klein zu halten). */
    private const COLS = 't.id,t.workspace_id,t.project_id,t.parent_id,t.milestone_id,t.title,t.status_id,t.priority,t.assignee_id,t.start_date,t.due_date,t.estimate_minutes,t.recurrence,t.completed_at,t.position,t.archived,t.created_by,t.created_at,t.updated_at';

    // ---------------------------------------------------------------- Lesen

    public static function projectTasks(int $pid, int $uid, array $f = []): array
    {
        $rows = DB::all('SELECT ' . self::COLS . ' FROM vt_tasks t WHERE t.project_id=? ORDER BY t.position, t.id', [$pid]);
        $list = self::hydrate($rows, $uid, true);
        return self::filter($list, $f);
    }

    public static function workspaceTasks(int $wid, int $uid, array $f = []): array
    {
        $rows = DB::all('SELECT ' . self::COLS . ' FROM vt_tasks t WHERE t.workspace_id=? AND t.archived=0 ORDER BY t.due_date IS NULL, t.due_date, t.id LIMIT 2000', [$wid]);
        return self::filter(self::hydrate($rows, $uid, false), $f);
    }

    public static function myTasks(int $uid, array $f = []): array
    {
        $ws = Access::workspaceIds($uid);
        if (!$ws) return [];
        $rows = DB::all('SELECT DISTINCT ' . self::COLS . ' FROM vt_tasks t LEFT JOIN vt_task_participants tp ON tp.task_id=t.id
            WHERE t.workspace_id IN (' . DB::in($ws) . ') AND t.archived=0 AND (t.assignee_id=? OR tp.user_id=?)
            ORDER BY t.due_date IS NULL, t.due_date, t.id LIMIT 2000', [...$ws, $uid, $uid]);
        return self::filter(self::hydrate($rows, $uid, false), $f);
    }

    public static function filter(array $list, array $f): array
    {
        $statusKinds = [];
        if (!empty($f['open'])) {
            $statusKinds = array_column(DB::all('SELECT id,kind FROM vt_statuses'), 'kind', 'id');
        }
        $q = isset($f['q']) ? mb_strtolower(trim((string)$f['q'])) : '';
        return array_values(array_filter($list, function ($t) use ($f, $q, $statusKinds) {
            if ($q !== '' && !str_contains(mb_strtolower($t['title']), $q)) return false;
            if (isset($f['status_id']) && $f['status_id'] !== '' && (int)$t['status_id'] !== (int)$f['status_id']) return false;
            if (isset($f['assignee_id']) && $f['assignee_id'] !== '' && (int)$t['assignee_id'] !== (int)$f['assignee_id']) return false;
            if (isset($f['priority']) && $f['priority'] !== '' && (int)$t['priority'] !== (int)$f['priority']) return false;
            if (!empty($f['label_id']) && !in_array((int)$f['label_id'], $t['label_ids'], true)) return false;
            if (!empty($f['parent_id']) && (int)$t['parent_id'] !== (int)$f['parent_id']) return false;
            if (!empty($f['open']) && ($t['completed_at'] || in_array($statusKinds[$t['status_id']] ?? 'open', ['done', 'archived'], true))) return false;
            if (!empty($f['due_before']) && (!$t['due_date'] || $t['due_date'] > $f['due_before'])) return false;
            return true;
        }));
    }

    /** Reichert Aufgabenzeilen mit Labels, Beteiligten, Zählern, Abhängigkeiten, Zeit und Fortschritt an. */
    public static function hydrate(array $rows, int $uid, bool $tree): array
    {
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = DB::in($ids);
        $labels = $parts = $deps = $cl = $cm = $at = $tm = $subs = $running = [];
        foreach (DB::all("SELECT task_id,label_id FROM vt_task_labels WHERE task_id IN ($in)", $ids) as $r) $labels[$r['task_id']][] = (int)$r['label_id'];
        foreach (DB::all("SELECT task_id,user_id FROM vt_task_participants WHERE task_id IN ($in)", $ids) as $r) $parts[$r['task_id']][] = (int)$r['user_id'];
        foreach (DB::all("SELECT d.task_id, d.depends_on_id, (x.completed_at IS NULL) AS open_dep FROM vt_task_deps d JOIN vt_tasks x ON x.id=d.depends_on_id WHERE d.task_id IN ($in)", $ids) as $r) {
            $deps[$r['task_id']][] = ['id' => (int)$r['depends_on_id'], 'open' => (bool)$r['open_dep']];
        }
        foreach (DB::all("SELECT c.task_id, COUNT(i.id) total, COALESCE(SUM(i.done),0) done FROM vt_checklists c JOIN vt_checklist_items i ON i.checklist_id=c.id WHERE c.task_id IN ($in) GROUP BY c.task_id", $ids) as $r) $cl[$r['task_id']] = [(int)$r['total'], (int)$r['done']];
        foreach (DB::all("SELECT entity_id, COUNT(*) n FROM vt_comments WHERE entity='task' AND entity_id IN ($in) GROUP BY entity_id", $ids) as $r) $cm[$r['entity_id']] = (int)$r['n'];
        foreach (DB::all("SELECT entity_id, COUNT(*) n FROM vt_attachments WHERE entity='task' AND entity_id IN ($in) GROUP BY entity_id", $ids) as $r) $at[$r['entity_id']] = (int)$r['n'];
        foreach (DB::all("SELECT task_id, COALESCE(SUM(minutes),0) m FROM vt_time_entries WHERE task_id IN ($in) AND ended_at IS NOT NULL GROUP BY task_id", $ids) as $r) $tm[$r['task_id']] = (int)$r['m'];
        foreach (DB::all("SELECT task_id, started_at FROM vt_time_entries WHERE task_id IN ($in) AND ended_at IS NULL AND user_id=?", [...$ids, $uid]) as $r) $running[$r['task_id']] = $r['started_at'];
        foreach (DB::all("SELECT parent_id, COUNT(*) total, SUM(completed_at IS NOT NULL) done FROM vt_tasks WHERE parent_id IN ($in) GROUP BY parent_id", $ids) as $r) $subs[$r['parent_id']] = [(int)$r['total'], (int)$r['done']];

        $out = [];
        $byParent = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $openDeps = array_values(array_filter($deps[$id] ?? [], fn($d) => $d['open']));
            $item = [
                'id' => $id, 'workspace_id' => (int)$r['workspace_id'], 'project_id' => (int)$r['project_id'],
                'parent_id' => $r['parent_id'] !== null ? (int)$r['parent_id'] : null,
                'milestone_id' => $r['milestone_id'] !== null ? (int)$r['milestone_id'] : null,
                'title' => $r['title'], 'status_id' => $r['status_id'] !== null ? (int)$r['status_id'] : null,
                'priority' => (int)$r['priority'], 'assignee_id' => $r['assignee_id'] !== null ? (int)$r['assignee_id'] : null,
                'participant_ids' => $parts[$id] ?? [], 'label_ids' => $labels[$id] ?? [],
                'start_date' => $r['start_date'], 'due_date' => $r['due_date'],
                'estimate_minutes' => $r['estimate_minutes'] !== null ? (int)$r['estimate_minutes'] : null,
                'tracked_minutes' => $tm[$id] ?? 0, 'timer_started' => $running[$id] ?? null,
                'recurrence' => $r['recurrence'] ? json_decode((string)$r['recurrence'], true) : null,
                'completed_at' => $r['completed_at'], 'position' => (float)$r['position'], 'archived' => (bool)$r['archived'],
                'created_by' => $r['created_by'] !== null ? (int)$r['created_by'] : null,
                'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
                'comment_count' => $cm[$id] ?? 0, 'attachment_count' => $at[$id] ?? 0,
                'checklist_total' => $cl[$id][0] ?? 0, 'checklist_done' => $cl[$id][1] ?? 0,
                'subtask_total' => $subs[$id][0] ?? 0, 'subtask_done' => $subs[$id][1] ?? 0,
                'depends_on' => array_map(fn($d) => $d['id'], $deps[$id] ?? []),
                'blocked' => (bool)$openDeps, 'progress' => 0,
            ];
            $out[$id] = $item;
            $byParent[$item['parent_id'] ?? 0][] = $id;
        }
        // Fortschritt: Blatt = erledigt/Checkliste, Eltern = Mittelwert der Kinder (rekursiv)
        $memo = [];
        $calc = function (int $id) use (&$calc, &$out, &$memo, $byParent, $tree): int {
            if (isset($memo[$id])) return $memo[$id];
            $memo[$id] = 0; // Schutz vor Zyklen
            $t = &$out[$id];
            $kids = $byParent[$id] ?? [];
            if ($tree && $kids) {
                $sum = 0;
                foreach ($kids as $k) $sum += $calc($k);
                return $memo[$id] = $t['progress'] = (int)round($sum / count($kids));
            }
            if (!$tree && $t['subtask_total'] > 0) return $memo[$id] = $t['progress'] = (int)round(100 * $t['subtask_done'] / $t['subtask_total']);
            if ($t['completed_at']) return $memo[$id] = $t['progress'] = 100;
            if ($t['checklist_total'] > 0) return $memo[$id] = $t['progress'] = (int)round(100 * $t['checklist_done'] / $t['checklist_total']);
            return $memo[$id] = $t['progress'] = 0;
        };
        foreach ($ids as $id) $calc($id);
        return array_values($out);
    }

    public static function detail(int $tid, int $uid): array
    {
        $r = Access::task($uid, $tid);
        $row = DB::one('SELECT ' . self::COLS . ', t.description FROM vt_tasks t WHERE t.id=?', [$tid]);
        $kids = DB::all('SELECT ' . self::COLS . ' FROM vt_tasks t WHERE t.parent_id=? ORDER BY t.position, t.id', [$tid]);
        $item = self::hydrate([$row], $uid, false)[0];
        $item['description'] = (string)($row['description'] ?? '');
        $item['subtasks'] = self::hydrate($kids, $uid, false);
        $item['checklists'] = [];
        foreach (DB::all('SELECT id,title FROM vt_checklists WHERE task_id=? ORDER BY position,id', [$tid]) as $c) {
            $c['id'] = (int)$c['id'];
            $c['items'] = array_map(fn($i) => ['id' => (int)$i['id'], 'text' => $i['text'], 'done' => (bool)$i['done']],
                DB::all('SELECT id,text,done FROM vt_checklist_items WHERE checklist_id=? ORDER BY position,id', [$c['id']]));
            $item['checklists'][] = $c;
        }
        $item['dependencies'] = DB::all('SELECT x.id,x.title,x.completed_at IS NOT NULL AS done FROM vt_task_deps d JOIN vt_tasks x ON x.id=d.depends_on_id WHERE d.task_id=?', [$tid]);
        $item['dependents'] = DB::all('SELECT x.id,x.title FROM vt_task_deps d JOIN vt_tasks x ON x.id=d.task_id WHERE d.depends_on_id=?', [$tid]);
        $item['links'] = DB::all('SELECT x.id,x.title FROM vt_task_links l JOIN vt_tasks x ON x.id=IF(l.task_id=?,l.linked_id,l.task_id) WHERE l.task_id=? OR l.linked_id=?', [$tid, $tid, $tid]);
        $item['attachments'] = DB::all("SELECT a.id,a.filename,a.mime,a.size,a.created_at,a.user_id FROM vt_attachments a WHERE a.entity='task' AND a.entity_id=? ORDER BY a.id", [$tid]);
        $item['fields'] = [];
        foreach (DB::all('SELECT field_id,value FROM vt_task_field_values WHERE task_id=?', [$tid]) as $f) $item['fields'][(string)$f['field_id']] = $f['value'];
        $item['time_entries'] = DB::all('SELECT id,user_id,started_at,ended_at,minutes,note FROM vt_time_entries WHERE task_id=? ORDER BY started_at DESC LIMIT 100', [$tid]);
        $item['breadcrumb'] = self::ancestors($tid);
        return $item;
    }

    public static function ancestors(int $tid): array
    {
        $out = [];
        $cur = DB::val('SELECT parent_id FROM vt_tasks WHERE id=?', [$tid]);
        $guard = 0;
        while ($cur && $guard++ < self::MAX_DEPTH + 2) {
            $r = DB::one('SELECT id,title,parent_id FROM vt_tasks WHERE id=?', [$cur]);
            if (!$r) break;
            array_unshift($out, ['id' => (int)$r['id'], 'title' => $r['title']]);
            $cur = $r['parent_id'];
        }
        return $out;
    }

    public static function depth(?int $parentId): int
    {
        $d = 0;
        $cur = $parentId;
        while ($cur && $d <= self::MAX_DEPTH + 1) {
            $cur = DB::val('SELECT parent_id FROM vt_tasks WHERE id=?', [$cur]);
            $d++;
        }
        return $d;
    }

    // ---------------------------------------------------------------- Schreiben

    public static function create(array $project, int $uid, array $in): int
    {
        $wid = (int)$project['workspace_id'];
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '') throw new HttpError(422, t('err.title_required'), 'validation');
        $parent = null;
        if (!empty($in['parent_id'])) {
            $parent = DB::one('SELECT id,project_id FROM vt_tasks WHERE id=?', [(int)$in['parent_id']]);
            if (!$parent || (int)$parent['project_id'] !== (int)$project['id']) throw new HttpError(422, t('err.parent_invalid'), 'validation');
            if (self::depth((int)$parent['id']) >= self::MAX_DEPTH) throw new HttpError(422, t('err.depth'), 'validation');
        }
        $statusId = isset($in['status_id']) ? (int)$in['status_id'] : self::defaultStatus($wid);
        self::assertStatus($wid, $statusId);
        $assignee = self::validAssignee($wid, $in['assignee_id'] ?? null);
        $pos = (float)DB::val('SELECT COALESCE(MAX(position),0)+1024 FROM vt_tasks WHERE project_id=? AND parent_id <=> ?', [$project['id'], $parent['id'] ?? null]);
        $id = DB::tx(function () use ($project, $wid, $uid, $in, $title, $parent, $statusId, $assignee, $pos) {
            $kind = DB::val('SELECT kind FROM vt_statuses WHERE id=?', [$statusId]);
            $id = DB::insert('vt_tasks', [
                'workspace_id' => $wid, 'project_id' => $project['id'], 'parent_id' => $parent['id'] ?? null,
                'milestone_id' => self::validMilestone((int)$project['id'], $in['milestone_id'] ?? null),
                'title' => mb_substr($title, 0, 255), 'description' => Html::clean($in['description'] ?? ''),
                'status_id' => $statusId, 'priority' => max(0, min(4, (int)($in['priority'] ?? 2))),
                'assignee_id' => $assignee, 'start_date' => valid_date($in['start_date'] ?? null), 'due_date' => valid_date($in['due_date'] ?? null),
                'estimate_minutes' => isset($in['estimate_minutes']) && $in['estimate_minutes'] !== '' ? max(0, (int)$in['estimate_minutes']) : null,
                'recurrence' => self::cleanRecurrence($in['recurrence'] ?? null),
                'completed_at' => in_array($kind, ['done'], true) ? now() : null,
                'position' => $pos, 'created_by' => $uid,
            ]);
            if (!empty($in['label_ids'])) self::setLabels($id, $wid, (array)$in['label_ids']);
            if (!empty($in['participant_ids'])) self::setParticipants($id, $wid, (array)$in['participant_ids']);
            Activity::log($wid, (int)$project['id'], $id, 'task.created', ['title' => $title]);
            return $id;
        });
        $link = "/w/$wid/p/{$project['id']}?task=$id";
        if ($assignee) Notifier::notify($assignee, 'assigned', t('notif.assigned', ['title' => $title]), $project['name'], $link, $uid);
        return $id;
    }

    public static function update(array $task, int $uid, array $in): void
    {
        $wid = (int)$task['workspace_id'];
        $tid = (int)$task['id'];
        $data = [];
        $changes = [];
        if (array_key_exists('title', $in)) {
            $t = trim((string)$in['title']);
            if ($t === '') throw new HttpError(422, t('err.title_required'), 'validation');
            $data['title'] = mb_substr($t, 0, 255);
        }
        if (array_key_exists('description', $in)) $data['description'] = Html::clean((string)$in['description']);
        if (array_key_exists('priority', $in)) $data['priority'] = max(0, min(4, (int)$in['priority']));
        if (array_key_exists('start_date', $in)) $data['start_date'] = valid_date($in['start_date']);
        if (array_key_exists('due_date', $in)) $data['due_date'] = valid_date($in['due_date']);
        if (array_key_exists('estimate_minutes', $in)) $data['estimate_minutes'] = ($in['estimate_minutes'] === null || $in['estimate_minutes'] === '') ? null : max(0, (int)$in['estimate_minutes']);
        if (array_key_exists('recurrence', $in)) $data['recurrence'] = self::cleanRecurrence($in['recurrence']);
        if (array_key_exists('milestone_id', $in)) $data['milestone_id'] = self::validMilestone((int)$task['project_id'], $in['milestone_id']);
        if (array_key_exists('archived', $in)) $data['archived'] = (int)(bool)$in['archived'];
        if (!empty($data['start_date']) && !empty($data['due_date']) && $data['start_date'] > $data['due_date']) throw new HttpError(422, t('err.date_order'), 'validation');
        if (array_key_exists('assignee_id', $in)) {
            $a = self::validAssignee($wid, $in['assignee_id']);
            if ($a !== ($task['assignee_id'] !== null ? (int)$task['assignee_id'] : null)) {
                $data['assignee_id'] = $a;
                $changes['assignee'] = $a;
            }
        }
        $becameDone = false;
        if (array_key_exists('status_id', $in) && (int)$in['status_id'] !== (int)$task['status_id']) {
            $sid = (int)$in['status_id'];
            self::assertStatus($wid, $sid);
            $kind = (string)DB::val('SELECT kind FROM vt_statuses WHERE id=?', [$sid]);
            if (in_array($kind, ['active', 'done'], true)) {
                $blockers = DB::col('SELECT x.title FROM vt_task_deps d JOIN vt_tasks x ON x.id=d.depends_on_id WHERE d.task_id=? AND x.completed_at IS NULL', [$tid]);
                if ($blockers) throw new HttpError(409, t('err.blocked', ['tasks' => implode(', ', array_slice($blockers, 0, 3))]), 'blocked');
            }
            $data['status_id'] = $sid;
            $data['completed_at'] = $kind === 'done' ? ($task['completed_at'] ?: now()) : null;
            if ($kind === 'archived') $data['archived'] = 1;
            elseif ((int)$task['archived'] && !array_key_exists('archived', $in)) $data['archived'] = 0;
            $becameDone = $kind === 'done' && !$task['completed_at'];
            $changes['status'] = $sid;
        }
        DB::tx(function () use ($task, $tid, $wid, $in, $data) {
            if ($data) DB::update('vt_tasks', $data, 'id=?', [$tid]);
            if (array_key_exists('label_ids', $in)) self::setLabels($tid, $wid, (array)$in['label_ids']);
            if (array_key_exists('participant_ids', $in)) self::setParticipants($tid, $wid, (array)$in['participant_ids']);
        });
        if ($changes) Activity::log($wid, (int)$task['project_id'], $tid, 'task.updated', $changes);
        $link = "/w/$wid/p/{$task['project_id']}?task=$tid";
        $title = $data['title'] ?? $task['title'];
        if (isset($changes['assignee']) && $changes['assignee']) Notifier::notify((int)$changes['assignee'], 'assigned', t('notif.assigned', ['title' => $title]), null, $link, $uid);
        if (isset($changes['status'])) {
            $watchers = array_filter([(int)($task['assignee_id'] ?? 0), (int)($task['created_by'] ?? 0)]);
            $sn = DB::val('SELECT name FROM vt_statuses WHERE id=?', [$changes['status']]);
            Notifier::notifyMany($watchers, 'task_status', t('notif.status', ['title' => $title, 'status' => $sn]), null, $link, $uid);
        }
        if ($becameDone) self::spawnRecurrence(DB::one('SELECT * FROM vt_tasks WHERE id=?', [$tid]));
    }

    public static function delete(array $task): void
    {
        DB::tx(function () use ($task) {
            Activity::log((int)$task['workspace_id'], (int)$task['project_id'], null, 'task.deleted', ['title' => $task['title']]);
            self::deleteFiles((int)$task['id']);
            DB::exec('DELETE FROM vt_tasks WHERE id=?', [$task['id']]);
        });
    }

    private static function deleteFiles(int $tid): void
    {
        $ids = [$tid, ...array_map('intval', DB::col('WITH RECURSIVE r AS (SELECT id FROM vt_tasks WHERE parent_id=? UNION ALL SELECT t.id FROM vt_tasks t JOIN r ON t.parent_id=r.id) SELECT id FROM r', [$tid]))];
        foreach (DB::all("SELECT id,stored_name FROM vt_attachments WHERE entity='task' AND entity_id IN (" . DB::in($ids) . ')', $ids) as $a) {
            @unlink(APP_ROOT . '/storage/uploads/' . $a['stored_name']);
            DB::exec('DELETE FROM vt_attachments WHERE id=?', [$a['id']]);
        }
    }

    /** Verschiebt/ordnet eine Aufgabe (Drag & Drop): Status, Eltern, Position. */
    public static function move(array $task, int $uid, array $in): void
    {
        $tid = (int)$task['id'];
        $upd = [];
        if (array_key_exists('parent_id', $in)) {
            $np = $in['parent_id'] ? (int)$in['parent_id'] : null;
            if ($np) {
                $p = DB::one('SELECT id,project_id FROM vt_tasks WHERE id=?', [$np]);
                if (!$p || (int)$p['project_id'] !== (int)$task['project_id']) throw new HttpError(422, t('err.parent_invalid'), 'validation');
                if ($np === $tid || self::isDescendant($np, $tid)) throw new HttpError(422, t('err.parent_cycle'), 'validation');
                if (self::depth($np) >= self::MAX_DEPTH) throw new HttpError(422, t('err.depth'), 'validation');
            }
            $upd['parent_id'] = $np;
        }
        if (isset($in['position'])) $upd['position'] = (float)$in['position'];
        elseif (isset($in['before_id']) || isset($in['after_id'])) {
            $upd['position'] = self::positionBetween((int)$task['project_id'], array_key_exists('parent_id', $upd) ? $upd['parent_id'] : $task['parent_id'], $in['before_id'] ?? null, $in['after_id'] ?? null);
        }
        if ($upd) DB::update('vt_tasks', $upd, 'id=?', [$tid]);
        if (array_key_exists('status_id', $in) || array_key_exists('assignee_id', $in) || array_key_exists('priority', $in)) {
            self::update(DB::one('SELECT * FROM vt_tasks WHERE id=?', [$tid]), $uid, array_intersect_key($in, array_flip(['status_id', 'assignee_id', 'priority'])));
        }
    }

    private static function positionBetween(int $pid, ?int $parent, mixed $before, mixed $after): float
    {
        $pos = fn($id) => $id ? DB::val('SELECT position FROM vt_tasks WHERE id=? AND project_id=?', [(int)$id, $pid]) : null;
        $b = $pos($before);
        $a = $pos($after);
        if ($b !== null && $a !== null) return ((float)$b + (float)$a) / 2;
        if ($b !== null) return (float)$b + 1024;
        if ($a !== null) return (float)$a - 1024;
        return (float)DB::val('SELECT COALESCE(MAX(position),0)+1024 FROM vt_tasks WHERE project_id=? AND parent_id <=> ?', [$pid, $parent]);
    }

    public static function isDescendant(int $candidate, int $ancestor): bool
    {
        $cur = $candidate;
        for ($i = 0; $i < 50 && $cur; $i++) {
            $cur = (int)DB::val('SELECT parent_id FROM vt_tasks WHERE id=?', [$cur]);
            if ($cur === $ancestor) return true;
        }
        return false;
    }

    // ---------------------------------------------------------------- Hilfsfunktionen

    public static function defaultStatus(int $wid): ?int
    {
        $id = DB::val("SELECT id FROM vt_statuses WHERE workspace_id=? AND kind='open' ORDER BY position LIMIT 1", [$wid]);
        return $id ? (int)$id : null;
    }

    private static function assertStatus(int $wid, ?int $sid): void
    {
        if ($sid === null) return;
        if (!DB::val('SELECT 1 FROM vt_statuses WHERE id=? AND workspace_id=?', [$sid, $wid])) throw new HttpError(422, t('err.status_invalid'), 'validation');
    }

    private static function validAssignee(int $wid, mixed $a): ?int
    {
        if ($a === null || $a === '' || $a === 0) return null;
        if (!Access::isMember($wid, (int)$a)) throw new HttpError(422, t('err.assignee_invalid'), 'validation');
        return (int)$a;
    }

    private static function validMilestone(int $pid, mixed $m): ?int
    {
        if (!$m) return null;
        return DB::val('SELECT id FROM vt_milestones WHERE id=? AND project_id=?', [(int)$m, $pid]) ? (int)$m : null;
    }

    public static function setLabels(int $tid, int $wid, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $valid = $ids ? array_map('intval', DB::col('SELECT id FROM vt_labels WHERE workspace_id=? AND id IN (' . DB::in($ids) . ')', [$wid, ...$ids])) : [];
        DB::exec('DELETE FROM vt_task_labels WHERE task_id=?', [$tid]);
        foreach ($valid as $l) DB::exec('INSERT IGNORE INTO vt_task_labels (task_id,label_id) VALUES (?,?)', [$tid, $l]);
    }

    public static function setParticipants(int $tid, int $wid, array $ids): void
    {
        $valid = Access::membersOnly($wid, $ids);
        DB::exec('DELETE FROM vt_task_participants WHERE task_id=?', [$tid]);
        foreach ($valid as $u) DB::exec('INSERT IGNORE INTO vt_task_participants (task_id,user_id) VALUES (?,?)', [$tid, $u]);
    }

    // ---------------------------------------------------------------- Wiederholungen

    public static function cleanRecurrence(mixed $r): ?string
    {
        if (!is_array($r) || empty($r['unit'])) return null;
        $unit = in_array($r['unit'], ['day', 'week', 'month', 'year'], true) ? $r['unit'] : null;
        if (!$unit) return null;
        $mode = ($r['mode'] ?? 'on_complete') === 'on_schedule' ? 'on_schedule' : 'on_complete';
        $out = ['unit' => $unit, 'interval' => max(1, min(365, (int)($r['interval'] ?? 1))), 'mode' => $mode];
        if (!empty($r['until']) && valid_date($r['until'])) $out['until'] = valid_date($r['until']);
        if ($mode === 'on_schedule') $out['next_at'] = valid_date($r['next_at'] ?? null) ?? date('Y-m-d');
        return json_encode($out);
    }

    public static function shift(string $date, array $rec): string
    {
        $d = new \DateTimeImmutable($date);
        return $d->modify('+' . (int)$rec['interval'] . ' ' . $rec['unit'])->format('Y-m-d');
    }

    /** Erzeugt bei Abschluss die nächste Wiederholung (Modus on_complete). */
    public static function spawnRecurrence(?array $task): ?int
    {
        if (!$task || !$task['recurrence']) return null;
        $rec = json_decode((string)$task['recurrence'], true);
        if (!is_array($rec) || ($rec['mode'] ?? 'on_complete') !== 'on_complete') return null;
        $base = $task['due_date'] ?: date('Y-m-d');
        $next = self::shift($base, $rec);
        if (!empty($rec['until']) && $next > $rec['until']) return null;
        // die abgeschlossene Instanz gibt die Wiederholung ab, damit nie doppelt erzeugt wird
        DB::exec('UPDATE vt_tasks SET recurrence=NULL WHERE id=?', [$task['id']]);
        return self::cloneTask($task, $next, $rec);
    }

    public static function cloneTask(array $task, string $newDue, array $rec, ?int $newParent = null, bool $root = true): int
    {
        $shiftDays = $task['due_date'] ? (int)((strtotime($newDue) - strtotime($task['due_date'])) / 86400) : 0;
        $start = ($task['start_date'] && $root) ? date('Y-m-d', strtotime($task['start_date'] . " +$shiftDays days")) : null;
        $wid = (int)$task['workspace_id'];
        $pos = (float)DB::val('SELECT COALESCE(MAX(position),0)+1024 FROM vt_tasks WHERE project_id=? AND parent_id <=> ?', [$task['project_id'], $root ? $task['parent_id'] : $newParent]);
        $id = DB::insert('vt_tasks', [
            'workspace_id' => $wid, 'project_id' => $task['project_id'], 'parent_id' => $root ? $task['parent_id'] : $newParent,
            'milestone_id' => $task['milestone_id'], 'title' => $task['title'], 'description' => $task['description'],
            'status_id' => self::defaultStatus($wid), 'priority' => $task['priority'], 'assignee_id' => $task['assignee_id'],
            'start_date' => $start, 'due_date' => $root ? $newDue : ($task['due_date'] ? date('Y-m-d', strtotime($task['due_date'] . " +$shiftDays days")) : null),
            'estimate_minutes' => $task['estimate_minutes'], 'recurrence' => $root ? json_encode($rec) : null,
            'position' => $pos, 'created_by' => $task['created_by'],
        ]);
        DB::exec('INSERT INTO vt_task_labels (task_id,label_id) SELECT ?,label_id FROM vt_task_labels WHERE task_id=?', [$id, $task['id']]);
        DB::exec('INSERT INTO vt_task_participants (task_id,user_id) SELECT ?,user_id FROM vt_task_participants WHERE task_id=?', [$id, $task['id']]);
        foreach (DB::all('SELECT id,title,position FROM vt_checklists WHERE task_id=?', [$task['id']]) as $c) {
            $cid = DB::insert('vt_checklists', ['task_id' => $id, 'title' => $c['title'], 'position' => $c['position']]);
            DB::exec('INSERT INTO vt_checklist_items (checklist_id,text,done,position) SELECT ?,text,0,position FROM vt_checklist_items WHERE checklist_id=?', [$cid, $c['id']]);
        }
        foreach (DB::all('SELECT * FROM vt_tasks WHERE parent_id=? ORDER BY position', [$task['id']]) as $kid) {
            self::cloneTask($kid, $newDue, $rec, $id, false);
        }
        if ($root) {
            Activity::log($wid, (int)$task['project_id'], $id, 'task.recurred', ['title' => $task['title']]);
            if ($task['assignee_id']) Notifier::notify((int)$task['assignee_id'], 'assigned', t('notif.recurred', ['title' => $task['title']]), null, "/w/$wid/p/{$task['project_id']}?task=$id", null);
        }
        return $id;
    }

    /** Cron: zeitgesteuerte Wiederholungen (Modus on_schedule). */
    public static function runScheduledRecurrences(): int
    {
        $n = 0;
        $today = date('Y-m-d');
        $rows = DB::all("SELECT * FROM vt_tasks WHERE recurrence IS NOT NULL AND recurrence LIKE '%on_schedule%' AND archived=0 LIMIT 500");
        foreach ($rows as $t) {
            $rec = json_decode((string)$t['recurrence'], true);
            if (!is_array($rec) || ($rec['mode'] ?? '') !== 'on_schedule') continue;
            $guard = 0;
            while (($rec['next_at'] ?? '9999') <= $today && $guard++ < 12) {
                if (!empty($rec['until']) && $rec['next_at'] > $rec['until']) {
                    DB::exec('UPDATE vt_tasks SET recurrence=NULL WHERE id=?', [$t['id']]);
                    break;
                }
                $newRec = $rec;
                $newRec['next_at'] = self::shift($rec['next_at'], $rec);
                $due = $rec['next_at'];
                $clone = $t;
                $clone['due_date'] = $t['due_date'] ? $due : null;
                $clone['start_date'] = null;
                $newId = self::cloneTask($clone, $due, ['unit' => $rec['unit'], 'interval' => $rec['interval'], 'mode' => 'on_complete'] + ($rec['until'] ?? null ? ['until' => $rec['until']] : []));
                // Klone sind Einzelinstanzen: Wiederholung beim Original fortschreiben
                DB::exec('UPDATE vt_tasks SET recurrence=NULL WHERE id=?', [$newId]);
                $rec = $newRec;
                DB::exec('UPDATE vt_tasks SET recurrence=? WHERE id=?', [json_encode($rec), $t['id']]);
                $n++;
            }
        }
        return $n;
    }
}
