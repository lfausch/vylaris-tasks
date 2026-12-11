<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, Html, HttpError, Request, Security};
use VT\Services\{Access, Activity, Notifier, TaskService, TemplateService};

final class ProjectController
{
    private const STATUSES = ['planned', 'active', 'on_hold', 'completed', 'archived'];

    private static function shape(array $p, bool $full = false): array
    {
        $pid = (int)$p['id'];
        $o = [
            'id' => $pid, 'workspace_id' => (int)$p['workspace_id'], 'name' => $p['name'], 'icon' => $p['icon'], 'color' => $p['color'],
            'image' => $p['image'] ? url('projectimg/' . $pid) : null,
            'priority' => (int)$p['priority'], 'status' => $p['status'], 'start_date' => $p['start_date'], 'end_date' => $p['end_date'],
            'owner_id' => $p['owner_id'] !== null ? (int)$p['owner_id'] : null, 'created_at' => $p['created_at'], 'updated_at' => $p['updated_at'],
            'member_ids' => array_map('intval', DB::col('SELECT user_id FROM vt_project_members WHERE project_id=?', [$pid])),
            'label_ids' => array_map('intval', DB::col('SELECT label_id FROM vt_project_labels WHERE project_id=?', [$pid])),
        ];
        if ($full) {
            $o['description'] = (string)$p['description'];
            $o['milestones'] = array_map(fn($m) => ['id' => (int)$m['id'], 'title' => $m['title'], 'due_date' => $m['due_date'], 'done' => (bool)$m['done']], DB::all('SELECT * FROM vt_milestones WHERE project_id=? ORDER BY position,id', [$pid]));
            $o['goals'] = array_map(fn($g) => ['id' => (int)$g['id'], 'title' => $g['title'], 'done' => (bool)$g['done']], DB::all('SELECT * FROM vt_goals WHERE project_id=? ORDER BY position,id', [$pid]));
            $o['channel_id'] = self::channelId($pid, (int)$p['workspace_id']);
        }
        return $o;
    }

    public static function channelId(int $pid, int $wid): int
    {
        $id = DB::val("SELECT id FROM vt_channels WHERE type='project' AND project_id=?", [$pid]);
        if ($id) return (int)$id;
        return DB::insert('vt_channels', ['type' => 'project', 'workspace_id' => $wid, 'project_id' => $pid]);
    }

    /** Projektliste inkl. Fortschritt und Aufgabenzahlen (eine Abfrage-Gruppe, keine N+1). */
    public static function index(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $rows = DB::all('SELECT * FROM vt_projects WHERE workspace_id=? ORDER BY FIELD(status,\'active\',\'planned\',\'on_hold\',\'completed\',\'archived\'), name', [$w['id']]);
        return self::withStats($rows);
    }

    public static function withStats(array $rows): array
    {
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = DB::in($ids);
        $tasks = [];
        foreach (DB::all("SELECT project_id, COUNT(*) total, SUM(completed_at IS NOT NULL) done, SUM(completed_at IS NULL AND due_date < CURDATE()) overdue FROM vt_tasks WHERE project_id IN ($in) AND archived=0 GROUP BY project_id", $ids) as $r) $tasks[$r['project_id']] = $r;
        // Fortschritt: Mittel über oberste Aufgaben (rekursiv) — für die Übersicht vereinfacht über alle Blattaufgaben
        $leaf = [];
        foreach (DB::all("SELECT t.project_id, COUNT(*) total, SUM(t.completed_at IS NOT NULL) done FROM vt_tasks t WHERE t.project_id IN ($in) AND t.archived=0 AND NOT EXISTS (SELECT 1 FROM vt_tasks c WHERE c.parent_id=t.id) GROUP BY t.project_id", $ids) as $r) $leaf[$r['project_id']] = $r;
        $out = [];
        foreach ($rows as $row) {
            $s = self::shape($row);
            $id = $s['id'];
            $s['task_total'] = (int)($tasks[$id]['total'] ?? 0);
            $s['task_done'] = (int)($tasks[$id]['done'] ?? 0);
            $s['task_overdue'] = (int)($tasks[$id]['overdue'] ?? 0);
            $lt = (int)($leaf[$id]['total'] ?? 0);
            $s['progress'] = $lt > 0 ? (int)round(100 * (int)$leaf[$id]['done'] / $lt) : 0;
            $out[] = $s;
        }
        return $out;
    }

    public static function create(Request $r, array $p): array
    {
        $uid = Auth::id();
        $w = Access::workspace($uid, (int)$p['id']);
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $tpl = null;
        if ($r->int('template_id')) {
            $row = DB::one('SELECT * FROM vt_templates WHERE id=? AND workspace_id=?', [$r->int('template_id'), $w['id']]);
            if (!$row) throw new HttpError(404, t('err.not_found'), 'not_found');
            $tpl = json_decode((string)$row['data'], true);
        }
        $start = valid_date($r->input('start_date'));
        $end = valid_date($r->input('end_date'));
        if ($tpl && $start && !$end && !empty($tpl['duration_days'])) $end = date('Y-m-d', strtotime($start . ' +' . (int)$tpl['duration_days'] . ' days'));
        $id = DB::tx(function () use ($uid, $w, $name, $r, $tpl, $start, $end) {
            $id = DB::insert('vt_projects', [
                'workspace_id' => $w['id'], 'name' => mb_substr($name, 0, 160),
                'description' => Html::clean($r->input('description') ?? ($tpl['description'] ?? '')),
                'icon' => WorkspaceController::icon($r->str('icon', $tpl['icon'] ?? 'bx-folder')) ?: 'bx-folder',
                'color' => valid_color($r->str('color') ?: ($tpl['color'] ?? null)),
                'priority' => max(0, min(4, (int)$r->input('priority', $tpl['priority'] ?? 2))),
                'status' => in_array($r->str('status'), self::STATUSES, true) ? $r->str('status') : ($tpl['status'] ?? 'active'),
                'start_date' => $start, 'end_date' => $end, 'owner_id' => Access::isMember((int)$w['id'], (int)$r->int('owner_id', $uid)) ? (int)$r->int('owner_id', $uid) : $uid,
                'created_by' => $uid,
            ]);
            DB::insert('vt_project_members', ['project_id' => $id, 'user_id' => $uid]);
            DB::insert('vt_channels', ['type' => 'project', 'workspace_id' => $w['id'], 'project_id' => $id]);
            if ($tpl) TemplateService::apply(DB::one('SELECT * FROM vt_projects WHERE id=?', [$id]), TemplateService::clean($tpl), $uid);
            Activity::log((int)$w['id'], $id, null, 'project.created', ['name' => $name]);
            return $id;
        });
        return self::show($r, ['id' => $id]);
    }

    public static function show(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        return self::withStats([$proj])[0] + self::shape($proj, true);
    }

    public static function update(Request $r, array $p): array
    {
        $uid = Auth::id();
        $proj = Access::project($uid, (int)$p['id']);
        $wid = (int)$proj['workspace_id'];
        $d = [];
        if ($r->input('name') !== null) {
            if (trim($r->str('name')) === '') throw new HttpError(422, t('err.name_required'), 'validation');
            $d['name'] = mb_substr(trim($r->str('name')), 0, 160);
        }
        if ($r->input('description') !== null) $d['description'] = Html::clean((string)$r->input('description'));
        if ($r->input('icon') !== null) $d['icon'] = WorkspaceController::icon($r->str('icon'));
        if ($r->input('color') !== null) $d['color'] = valid_color($r->str('color'));
        if ($r->input('priority') !== null) $d['priority'] = max(0, min(4, (int)$r->input('priority')));
        if ($r->input('status') !== null && in_array($r->str('status'), self::STATUSES, true)) $d['status'] = $r->str('status');
        if (array_key_exists('start_date', $r->body)) $d['start_date'] = valid_date($r->body['start_date']);
        if (array_key_exists('end_date', $r->body)) $d['end_date'] = valid_date($r->body['end_date']);
        if (!empty($d['start_date'] ?? $proj['start_date']) && !empty($d['end_date'] ?? $proj['end_date']) && ($d['start_date'] ?? $proj['start_date']) > ($d['end_date'] ?? $proj['end_date'])) {
            throw new HttpError(422, t('err.date_order'), 'validation');
        }
        if (array_key_exists('owner_id', $r->body)) {
            $o = $r->body['owner_id'] ? (int)$r->body['owner_id'] : null;
            if ($o && !Access::isMember($wid, $o)) throw new HttpError(422, t('err.assignee_invalid'), 'validation');
            $d['owner_id'] = $o;
            if ($o && $o !== (int)$proj['owner_id']) Notifier::notify($o, 'project', t('notif.project_owner', ['name' => $proj['name']]), null, "/w/$wid/p/{$proj['id']}", $uid);
        }
        DB::tx(function () use ($r, $proj, $wid, $d) {
            DB::update('vt_projects', $d, 'id=?', [$proj['id']]);
            if (array_key_exists('member_ids', $r->body)) {
                $m = Access::membersOnly($wid, (array)$r->body['member_ids']);
                DB::exec('DELETE FROM vt_project_members WHERE project_id=?', [$proj['id']]);
                foreach ($m as $u) DB::exec('INSERT IGNORE INTO vt_project_members (project_id,user_id) VALUES (?,?)', [$proj['id'], $u]);
            }
            if (array_key_exists('label_ids', $r->body)) {
                $ids = array_values(array_unique(array_map('intval', (array)$r->body['label_ids'])));
                $valid = $ids ? DB::col('SELECT id FROM vt_labels WHERE workspace_id=? AND id IN (' . DB::in($ids) . ')', [$wid, ...$ids]) : [];
                DB::exec('DELETE FROM vt_project_labels WHERE project_id=?', [$proj['id']]);
                foreach ($valid as $l) DB::exec('INSERT IGNORE INTO vt_project_labels (project_id,label_id) VALUES (?,?)', [$proj['id'], $l]);
            }
        });
        if ($d) {
            Activity::log($wid, (int)$proj['id'], null, 'project.updated', array_intersect_key($d, array_flip(['name', 'status', 'priority'])));
            if (isset($d['status']) && $d['status'] !== $proj['status']) {
                $members = array_map('intval', DB::col('SELECT user_id FROM vt_project_members WHERE project_id=?', [$proj['id']]));
                Notifier::notifyMany($members, 'project', t('notif.project_status', ['name' => $proj['name'], 'status' => t('project.status.' . $d['status'])]), null, "/w/$wid/p/{$proj['id']}", $uid);
            }
        }
        return self::show($r, $p);
    }

    public static function delete(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        foreach (DB::all("SELECT a.id,a.stored_name FROM vt_attachments a WHERE (a.entity='project' AND a.entity_id=?) OR (a.entity='task' AND a.entity_id IN (SELECT id FROM vt_tasks WHERE project_id=?)) OR (a.entity='message' AND a.entity_id IN (SELECT m.id FROM vt_messages m JOIN vt_channels c ON c.id=m.channel_id WHERE c.project_id=?))", [$proj['id'], $proj['id'], $proj['id']]) as $a) {
            @unlink(APP_ROOT . '/storage/uploads/' . $a['stored_name']);
            DB::exec('DELETE FROM vt_attachments WHERE id=?', [$a['id']]);
        }
        if ($proj['image']) @unlink(APP_ROOT . '/storage/uploads/' . $proj['image']);
        DB::exec('DELETE FROM vt_projects WHERE id=?', [$proj['id']]);
        Security::audit('project.delete', (string)$proj['id'], ['name' => $proj['name']]);
        return ['deleted' => true];
    }

    public static function image(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        if (empty($r->files['image'])) throw new HttpError(422, t('err.upload_failed'), 'validation');
        $f = Security::storeUpload($r->files['image'], 3 * 1048576, ['jpg', 'jpeg', 'png', 'webp', 'gif']);
        if ($proj['image']) @unlink(APP_ROOT . '/storage/uploads/' . $proj['image']);
        DB::update('vt_projects', ['image' => $f['stored_name']], 'id=?', [$proj['id']]);
        return ['image' => url('projectimg/' . $proj['id'])];
    }

    // ---- Meilensteine & Ziele

    public static function milestoneCreate(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        $title = trim($r->str('title'));
        if ($title === '') throw new HttpError(422, t('err.title_required'), 'validation');
        $id = DB::insert('vt_milestones', ['project_id' => $proj['id'], 'title' => mb_substr($title, 0, 160), 'due_date' => valid_date($r->input('due_date')),
            'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM vt_milestones WHERE project_id=?', [$proj['id']])]);
        Activity::log((int)$proj['workspace_id'], (int)$proj['id'], null, 'milestone.created', ['title' => $title]);
        return ['id' => $id];
    }

    public static function milestoneUpdate(Request $r, array $p): array
    {
        $m = DB::one('SELECT * FROM vt_milestones WHERE id=?', [(int)$p['id']]);
        if (!$m) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::project(Auth::id(), (int)$m['project_id']);
        $d = [];
        if ($r->input('title') !== null && trim($r->str('title')) !== '') $d['title'] = mb_substr(trim($r->str('title')), 0, 160);
        if (array_key_exists('due_date', $r->body)) $d['due_date'] = valid_date($r->body['due_date']);
        if ($r->input('done') !== null) $d['done'] = (int)(bool)$r->input('done');
        DB::update('vt_milestones', $d, 'id=?', [$m['id']]);
        return ['ok' => true];
    }

    public static function milestoneDelete(Request $r, array $p): array
    {
        $m = DB::one('SELECT * FROM vt_milestones WHERE id=?', [(int)$p['id']]);
        if (!$m) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::project(Auth::id(), (int)$m['project_id']);
        DB::exec('DELETE FROM vt_milestones WHERE id=?', [$m['id']]);
        return ['ok' => true];
    }

    public static function goalCreate(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        $title = trim($r->str('title'));
        if ($title === '') throw new HttpError(422, t('err.title_required'), 'validation');
        return ['id' => DB::insert('vt_goals', ['project_id' => $proj['id'], 'title' => mb_substr($title, 0, 200), 'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM vt_goals WHERE project_id=?', [$proj['id']])])];
    }

    public static function goalUpdate(Request $r, array $p): array
    {
        $g = DB::one('SELECT * FROM vt_goals WHERE id=?', [(int)$p['id']]);
        if (!$g) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::project(Auth::id(), (int)$g['project_id']);
        $d = [];
        if ($r->input('title') !== null && trim($r->str('title')) !== '') $d['title'] = mb_substr(trim($r->str('title')), 0, 200);
        if ($r->input('done') !== null) $d['done'] = (int)(bool)$r->input('done');
        DB::update('vt_goals', $d, 'id=?', [$g['id']]);
        return ['ok' => true];
    }

    public static function goalDelete(Request $r, array $p): array
    {
        $g = DB::one('SELECT * FROM vt_goals WHERE id=?', [(int)$p['id']]);
        if (!$g) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::project(Auth::id(), (int)$g['project_id']);
        DB::exec('DELETE FROM vt_goals WHERE id=?', [$g['id']]);
        return ['ok' => true];
    }

    public static function activities(Request $r, array $p): array
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        $rows = DB::all('SELECT a.id,a.task_id,a.user_id,a.action,a.data,a.created_at,u.name AS user_name,u.color AS user_color,t.title AS task_title
            FROM vt_activities a LEFT JOIN vt_users u ON u.id=a.user_id LEFT JOIN vt_tasks t ON t.id=a.task_id WHERE a.project_id=? ORDER BY a.id DESC LIMIT 60', [$proj['id']]);
        return array_map(fn($a) => $a + ['data' => $a['data'] ? json_decode($a['data'], true) : null], $rows);
    }

    // ---- Vorlagen

    public static function templates(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        return DB::all('SELECT id,name,description,created_at,(LENGTH(data)) AS size FROM vt_templates WHERE workspace_id=? ORDER BY name', [$w['id']]);
    }

    public static function templateShow(Request $r, array $p): array
    {
        $t = self::template((int)$p['id']);
        return ['id' => (int)$t['id'], 'workspace_id' => (int)$t['workspace_id'], 'name' => $t['name'], 'description' => $t['description'], 'data' => json_decode((string)$t['data'], true)];
    }

    private static function template(int $id): array
    {
        $t = DB::one('SELECT * FROM vt_templates WHERE id=?', [$id]);
        if (!$t) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$t['workspace_id']);
        return $t;
    }

    public static function templateFromProject(Request $r, array $p): array
    {
        $uid = Auth::id();
        $proj = Access::project($uid, (int)$p['id']);
        $name = trim($r->str('name')) ?: $proj['name'];
        $id = DB::insert('vt_templates', ['workspace_id' => $proj['workspace_id'], 'name' => mb_substr($name, 0, 120), 'description' => mb_substr($r->str('description'), 0, 1000),
            'data' => json_encode(TemplateService::serialize($proj), JSON_UNESCAPED_UNICODE), 'created_by' => $uid]);
        return ['id' => $id];
    }

    public static function templateCreate(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $data = TemplateService::clean(is_array($r->input('data')) ? $r->input('data') : []);
        return ['id' => DB::insert('vt_templates', ['workspace_id' => $w['id'], 'name' => mb_substr($name, 0, 120), 'description' => mb_substr($r->str('description'), 0, 1000), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_by' => Auth::id()])];
    }

    public static function templateUpdate(Request $r, array $p): array
    {
        $t = self::template((int)$p['id']);
        $d = [];
        if (trim($r->str('name')) !== '') $d['name'] = mb_substr(trim($r->str('name')), 0, 120);
        if ($r->input('description') !== null) $d['description'] = mb_substr($r->str('description'), 0, 1000);
        if (is_array($r->input('data'))) $d['data'] = json_encode(TemplateService::clean($r->input('data')), JSON_UNESCAPED_UNICODE);
        DB::update('vt_templates', $d, 'id=?', [$t['id']]);
        return ['ok' => true];
    }

    public static function templateDuplicate(Request $r, array $p): array
    {
        $t = self::template((int)$p['id']);
        return ['id' => DB::insert('vt_templates', ['workspace_id' => $t['workspace_id'], 'name' => mb_substr($t['name'] . ' ' . t('common.copy'), 0, 120), 'description' => $t['description'], 'data' => $t['data'], 'created_by' => Auth::id()])];
    }

    public static function templateDelete(Request $r, array $p): array
    {
        $t = self::template((int)$p['id']);
        DB::exec('DELETE FROM vt_templates WHERE id=?', [$t['id']]);
        return ['ok' => true];
    }
}
