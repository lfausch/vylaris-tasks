<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{DB, Html, HttpError};

/** Projektvorlagen: Serialisierung eines Projekts und Anwendung beim Erstellen. */
final class TemplateService
{
    public static function serialize(array $project): array
    {
        $wid = (int)$project['workspace_id'];
        $pid = (int)$project['id'];
        $anchor = $project['start_date'] ?: DB::val('SELECT MIN(COALESCE(start_date,due_date)) FROM vt_tasks WHERE project_id=?', [$pid]);
        $anchorTs = $anchor ? strtotime((string)$anchor) : null;
        $off = fn($d) => ($d && $anchorTs !== null) ? (int)round((strtotime((string)$d) - $anchorTs) / 86400) : null;
        $labels = DB::all('SELECT l.name,l.color FROM vt_project_labels pl JOIN vt_labels l ON l.id=pl.label_id WHERE pl.project_id=?', [$pid]);
        $ms = DB::all('SELECT id,title,due_date FROM vt_milestones WHERE project_id=? ORDER BY position,id', [$pid]);
        $msKeys = [];
        $msOut = [];
        foreach ($ms as $i => $m) {
            $msKeys[(int)$m['id']] = 'm' . ($i + 1);
            $msOut[] = ['key' => 'm' . ($i + 1), 'title' => $m['title'], 'offset_days' => $off($m['due_date'])];
        }
        $tasks = DB::all('SELECT * FROM vt_tasks WHERE project_id=? ORDER BY position,id', [$pid]);
        $stKind = array_column(DB::all('SELECT id,kind FROM vt_statuses WHERE workspace_id=?', [$wid]), 'kind', 'id');
        $stName = array_column(DB::all('SELECT id,name FROM vt_statuses WHERE workspace_id=?', [$wid]), 'name', 'id');
        $keyOf = [];
        foreach ($tasks as $i => $t) $keyOf[(int)$t['id']] = 't' . ($i + 1);
        $lbl = [];
        foreach (DB::all('SELECT tl.task_id,l.name FROM vt_task_labels tl JOIN vt_labels l ON l.id=tl.label_id JOIN vt_tasks t ON t.id=tl.task_id WHERE t.project_id=?', [$pid]) as $r) $lbl[$r['task_id']][] = $r['name'];
        $cls = [];
        foreach (DB::all('SELECT c.id,c.task_id,c.title FROM vt_checklists c JOIN vt_tasks t ON t.id=c.task_id WHERE t.project_id=? ORDER BY c.position,c.id', [$pid]) as $c) {
            $c['items'] = DB::col('SELECT text FROM vt_checklist_items WHERE checklist_id=? ORDER BY position,id', [$c['id']]);
            $cls[$c['task_id']][] = ['title' => $c['title'], 'items' => $c['items']];
        }
        $deps = [];
        foreach (DB::all('SELECT d.task_id,d.depends_on_id FROM vt_task_deps d JOIN vt_tasks t ON t.id=d.task_id WHERE t.project_id=?', [$pid]) as $d) {
            if (isset($keyOf[(int)$d['depends_on_id']])) $deps[$d['task_id']][] = $keyOf[(int)$d['depends_on_id']];
        }
        $children = [];
        foreach ($tasks as $t) $children[(int)($t['parent_id'] ?? 0)][] = $t;
        $build = function (array $t) use (&$build, $children, $keyOf, $lbl, $cls, $deps, $off, $msKeys, $stName): array {
            $id = (int)$t['id'];
            return [
                'key' => $keyOf[$id], 'title' => $t['title'], 'description' => (string)$t['description'], 'priority' => (int)$t['priority'],
                'status_name' => $stName[$t['status_id']] ?? null,
                'offset_start' => $off($t['start_date']), 'offset_due' => $off($t['due_date']),
                'estimate_minutes' => $t['estimate_minutes'] !== null ? (int)$t['estimate_minutes'] : null,
                'labels' => $lbl[$id] ?? [], 'checklists' => $cls[$id] ?? [], 'depends_on' => $deps[$id] ?? [],
                'milestone' => $t['milestone_id'] ? ($msKeys[(int)$t['milestone_id']] ?? null) : null,
                'recurrence' => $t['recurrence'] ? json_decode((string)$t['recurrence'], true) : null,
                'subtasks' => array_map($build, $children[$id] ?? []),
            ];
        };
        return [
            'description' => (string)$project['description'], 'priority' => (int)$project['priority'], 'status' => $project['status'] === 'archived' ? 'active' : $project['status'],
            'color' => $project['color'], 'icon' => $project['icon'], 'duration_days' => ($project['start_date'] && $project['end_date']) ? $off($project['end_date']) : null,
            'labels' => $labels, 'milestones' => $msOut,
            'goals' => DB::col('SELECT title FROM vt_goals WHERE project_id=? ORDER BY position,id', [$pid]),
            'tasks' => array_map($build, $children[0] ?? []),
        ];
    }

    /** Validiert/bereinigt Vorlagendaten (auch aus manueller Bearbeitung). */
    public static function clean(array $d): array
    {
        $cleanTask = function (array $t) use (&$cleanTask): array {
            return [
                'key' => preg_replace('/[^a-z0-9_]/i', '', (string)($t['key'] ?? '')) ?: ('t' . bin2hex(random_bytes(3))),
                'title' => mb_substr(trim((string)($t['title'] ?? 'Aufgabe')), 0, 255) ?: 'Aufgabe',
                'description' => Html::clean($t['description'] ?? ''),
                'priority' => max(0, min(4, (int)($t['priority'] ?? 2))),
                'status_name' => isset($t['status_name']) ? mb_substr((string)$t['status_name'], 0, 80) : null,
                'offset_start' => isset($t['offset_start']) && $t['offset_start'] !== '' && $t['offset_start'] !== null ? (int)$t['offset_start'] : null,
                'offset_due' => isset($t['offset_due']) && $t['offset_due'] !== '' && $t['offset_due'] !== null ? (int)$t['offset_due'] : null,
                'estimate_minutes' => isset($t['estimate_minutes']) && $t['estimate_minutes'] !== '' ? max(0, (int)$t['estimate_minutes']) : null,
                'labels' => array_values(array_filter(array_map(fn($l) => mb_substr(trim((string)$l), 0, 60), (array)($t['labels'] ?? [])))),
                'checklists' => array_values(array_map(fn($c) => ['title' => mb_substr((string)($c['title'] ?? 'Checkliste'), 0, 160), 'items' => array_values(array_filter(array_map(fn($i) => mb_substr(trim((string)$i), 0, 255), (array)($c['items'] ?? []))))], array_filter((array)($t['checklists'] ?? []), 'is_array'))),
                'depends_on' => array_values(array_filter(array_map(fn($k) => preg_replace('/[^a-z0-9_]/i', '', (string)$k), (array)($t['depends_on'] ?? [])))),
                'milestone' => isset($t['milestone']) ? preg_replace('/[^a-z0-9_]/i', '', (string)$t['milestone']) : null,
                'recurrence' => is_array($t['recurrence'] ?? null) ? $t['recurrence'] : null,
                'subtasks' => array_values(array_map($cleanTask, array_filter((array)($t['subtasks'] ?? []), 'is_array'))),
            ];
        };
        return [
            'description' => Html::clean($d['description'] ?? ''),
            'priority' => max(0, min(4, (int)($d['priority'] ?? 2))),
            'status' => in_array($d['status'] ?? 'active', ['planned', 'active', 'on_hold', 'completed'], true) ? $d['status'] : 'active',
            'color' => valid_color($d['color'] ?? null), 'icon' => preg_match('/^bx[a-z]?-[a-z0-9\-]{1,40}$/', (string)($d['icon'] ?? '')) ? $d['icon'] : 'bx-folder',
            'duration_days' => isset($d['duration_days']) && $d['duration_days'] !== '' && $d['duration_days'] !== null ? (int)$d['duration_days'] : null,
            'labels' => array_values(array_map(fn($l) => ['name' => mb_substr(trim((string)($l['name'] ?? '')), 0, 60), 'color' => valid_color($l['color'] ?? null, '#64748b')], array_filter((array)($d['labels'] ?? []), fn($l) => is_array($l) && trim((string)($l['name'] ?? '')) !== ''))),
            'milestones' => array_values(array_map(fn($m) => ['key' => preg_replace('/[^a-z0-9_]/i', '', (string)($m['key'] ?? '')) ?: ('m' . bin2hex(random_bytes(2))), 'title' => mb_substr(trim((string)($m['title'] ?? '')), 0, 160), 'offset_days' => isset($m['offset_days']) && $m['offset_days'] !== '' && $m['offset_days'] !== null ? (int)$m['offset_days'] : null], array_filter((array)($d['milestones'] ?? []), fn($m) => is_array($m) && trim((string)($m['title'] ?? '')) !== ''))),
            'goals' => array_values(array_filter(array_map(fn($g) => mb_substr(trim((string)$g), 0, 200), (array)($d['goals'] ?? [])))),
            'tasks' => array_values(array_map($cleanTask, array_filter((array)($d['tasks'] ?? []), 'is_array'))),
        ];
    }

    /** Erzeugt Inhalte in einem bestehenden Projekt aus Vorlagendaten. */
    public static function apply(array $project, array $tpl, int $uid): int
    {
        $wid = (int)$project['workspace_id'];
        $pid = (int)$project['id'];
        $anchor = strtotime($project['start_date'] ?: date('Y-m-d'));
        $date = fn($o) => $o === null ? null : date('Y-m-d', strtotime("+{$o} days", $anchor));
        $labelId = [];
        foreach (($tpl['labels'] ?? []) as $l) {
            $id = DB::val('SELECT id FROM vt_labels WHERE workspace_id=? AND name=?', [$wid, $l['name']]);
            if (!$id) $id = DB::insert('vt_labels', ['workspace_id' => $wid, 'name' => $l['name'], 'color' => $l['color']]);
            $labelId[$l['name']] = (int)$id;
            DB::exec('INSERT IGNORE INTO vt_project_labels (project_id,label_id) VALUES (?,?)', [$pid, $id]);
        }
        $msId = [];
        foreach (($tpl['milestones'] ?? []) as $i => $m) {
            $msId[$m['key']] = DB::insert('vt_milestones', ['project_id' => $pid, 'title' => $m['title'], 'due_date' => $date($m['offset_days']), 'position' => $i]);
        }
        foreach (($tpl['goals'] ?? []) as $i => $g) DB::insert('vt_goals', ['project_id' => $pid, 'title' => $g, 'position' => $i]);
        $statuses = DB::all('SELECT id,name,kind FROM vt_statuses WHERE workspace_id=? ORDER BY position', [$wid]);
        $defaultStatus = TaskService::defaultStatus($wid);
        $keyId = [];
        $deps = [];
        $count = 0;
        $make = function (array $t, ?int $parent) use (&$make, &$keyId, &$deps, &$count, $pid, $wid, $uid, $date, $labelId, $msId, $statuses, $defaultStatus): void {
            $sid = $defaultStatus;
            foreach ($statuses as $s) if ($t['status_name'] && mb_strtolower($s['name']) === mb_strtolower($t['status_name']) && $s['kind'] !== 'done') $sid = (int)$s['id'];
            $pos = (float)DB::val('SELECT COALESCE(MAX(position),0)+1024 FROM vt_tasks WHERE project_id=? AND parent_id <=> ?', [$pid, $parent]);
            $id = DB::insert('vt_tasks', [
                'workspace_id' => $wid, 'project_id' => $pid, 'parent_id' => $parent, 'milestone_id' => $msId[$t['milestone']] ?? null,
                'title' => $t['title'], 'description' => $t['description'], 'status_id' => $sid, 'priority' => $t['priority'],
                'start_date' => $date($t['offset_start']), 'due_date' => $date($t['offset_due']), 'estimate_minutes' => $t['estimate_minutes'],
                'recurrence' => TaskService::cleanRecurrence($t['recurrence']), 'position' => $pos, 'created_by' => $uid,
            ]);
            $count++;
            $keyId[$t['key']] = $id;
            foreach ($t['labels'] as $ln) {
                if (!isset($labelId[$ln])) {
                    $lid = DB::val('SELECT id FROM vt_labels WHERE workspace_id=? AND name=?', [$wid, $ln]) ?: DB::insert('vt_labels', ['workspace_id' => $wid, 'name' => $ln, 'color' => '#64748b']);
                    $labelId[$ln] = (int)$lid;
                }
                DB::exec('INSERT IGNORE INTO vt_task_labels (task_id,label_id) VALUES (?,?)', [$id, $labelId[$ln]]);
            }
            foreach ($t['checklists'] as $ci => $c) {
                $cid = DB::insert('vt_checklists', ['task_id' => $id, 'title' => $c['title'], 'position' => $ci]);
                foreach ($c['items'] as $ii => $txt) DB::insert('vt_checklist_items', ['checklist_id' => $cid, 'text' => $txt, 'position' => $ii]);
            }
            foreach ($t['depends_on'] as $dk) $deps[] = [$t['key'], $dk];
            foreach ($t['subtasks'] as $st) $make($st, $id);
        };
        foreach (($tpl['tasks'] ?? []) as $t) $make($t, null);
        foreach ($deps as [$from, $to]) {
            if (isset($keyId[$from], $keyId[$to]) && $keyId[$from] !== $keyId[$to]) DB::exec('INSERT IGNORE INTO vt_task_deps (task_id,depends_on_id) VALUES (?,?)', [$keyId[$from], $keyId[$to]]);
        }
        return $count;
    }
}
