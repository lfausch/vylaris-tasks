<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, Html, HttpError, Request, Security};
use VT\Services\{Access, Activity, Notifier};

final class WorkspaceController
{
    public const DEFAULT_STATUSES = [
        ['Offen', '#94a3b8', 'open'], ['Geplant', '#8b5cf6', 'open'], ['In Bearbeitung', '#3b82f6', 'active'],
        ['Wartet auf Rückmeldung', '#f59e0b', 'active'], ['In Prüfung', '#06b6d4', 'active'], ['Erledigt', '#10b981', 'done'], ['Archiviert', '#64748b', 'archived'],
    ];

    public static function index(Request $r): array
    {
        $uid = Auth::id();
        return DB::all('SELECT w.id,w.name,w.description,w.color,w.icon,w.created_at,
              (SELECT COUNT(*) FROM vt_workspace_members m2 WHERE m2.workspace_id=w.id) AS member_count,
              (SELECT COUNT(*) FROM vt_projects p WHERE p.workspace_id=w.id AND p.status<>\'archived\') AS project_count,
              (SELECT COUNT(*) FROM vt_tasks t WHERE t.workspace_id=w.id AND t.completed_at IS NULL AND t.archived=0) AS open_tasks
              FROM vt_workspaces w JOIN vt_workspace_members m ON m.workspace_id=w.id AND m.user_id=? WHERE w.archived=0 ORDER BY w.name', [$uid]);
    }

    public static function create(Request $r): array
    {
        $uid = Auth::id();
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $id = self::createWorkspace($uid, $name, $r->str('description'), valid_color($r->str('color')), self::icon($r->str('icon')));
        return self::show($r, ['id' => $id]);
    }

    public static function createWorkspace(int $uid, string $name, string $desc = '', string $color = '#6366f1', string $icon = 'bx-briefcase'): int
    {
        return DB::tx(function () use ($uid, $name, $desc, $color, $icon) {
            $id = DB::insert('vt_workspaces', ['name' => mb_substr($name, 0, 120), 'description' => mb_substr($desc, 0, 2000), 'color' => $color, 'icon' => $icon, 'created_by' => $uid]);
            DB::insert('vt_workspace_members', ['workspace_id' => $id, 'user_id' => $uid]);
            foreach (self::DEFAULT_STATUSES as $i => [$n, $c, $k]) DB::insert('vt_statuses', ['workspace_id' => $id, 'name' => $n, 'color' => $c, 'kind' => $k, 'position' => $i]);
            DB::insert('vt_channels', ['type' => 'workspace', 'workspace_id' => $id]);
            Security::audit('workspace.create', (string)$id, ['name' => $name], $uid);
            return $id;
        });
    }

    public static function icon(string $i): string
    {
        return preg_match('/^bx[a-z]?-[a-z0-9\-]{1,40}$/', $i) ? $i : 'bx-briefcase';
    }

    public static function show(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        return $w;
    }

    public static function update(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $d = [];
        if ($r->input('name') !== null) {
            $n = trim($r->str('name'));
            if ($n === '') throw new HttpError(422, t('err.name_required'), 'validation');
            $d['name'] = mb_substr($n, 0, 120);
        }
        if ($r->input('description') !== null) $d['description'] = mb_substr($r->str('description'), 0, 2000);
        if ($r->input('color') !== null) $d['color'] = valid_color($r->str('color'));
        if ($r->input('icon') !== null) $d['icon'] = self::icon($r->str('icon'));
        DB::update('vt_workspaces', $d, 'id=?', [$w['id']]);
        return self::show($r, $p);
    }

    public static function delete(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        if ((int)$w['created_by'] !== Auth::id() && !(int)Auth::user()['is_admin']) throw new HttpError(403, t('err.workspace_delete'), 'forbidden');
        self::purgeFiles((int)$w['id']);
        DB::exec('DELETE FROM vt_workspaces WHERE id=?', [$w['id']]);
        Security::audit('workspace.delete', (string)$w['id'], ['name' => $w['name']]);
        return ['deleted' => true];
    }

    private static function purgeFiles(int $wid): void
    {
        foreach (DB::all('SELECT id,stored_name FROM vt_attachments WHERE workspace_id=?', [$wid]) as $a) @unlink(APP_ROOT . '/storage/uploads/' . $a['stored_name']);
        DB::exec('DELETE FROM vt_attachments WHERE workspace_id=?', [$wid]);
    }

    /** Alle Stammdaten, die die Oberfläche eines Workspaces braucht, in einem Aufruf. */
    public static function meta(Request $r, array $p): array
    {
        $wid = (int)$p['id'];
        $w = Access::workspace(Auth::id(), $wid);
        return [
            'workspace' => $w,
            'members' => self::members($wid),
            'statuses' => array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'color' => $s['color'], 'kind' => $s['kind'], 'position' => (int)$s['position']],
                DB::all('SELECT * FROM vt_statuses WHERE workspace_id=? ORDER BY position,id', [$wid])),
            'labels' => array_map(fn($l) => ['id' => (int)$l['id'], 'name' => $l['name'], 'color' => $l['color']], DB::all('SELECT * FROM vt_labels WHERE workspace_id=? ORDER BY name', [$wid])),
            'fields' => array_map(fn($f) => ['id' => (int)$f['id'], 'name' => $f['name'], 'type' => $f['type'], 'options' => $f['options'] ? json_decode((string)$f['options'], true) : []],
                DB::all('SELECT * FROM vt_custom_fields WHERE workspace_id=? ORDER BY position,id', [$wid])),
            'templates' => DB::all('SELECT id,name,description FROM vt_templates WHERE workspace_id=? ORDER BY name', [$wid]),
            'views' => array_map(fn($v) => ['id' => (int)$v['id'], 'name' => $v['name'], 'project_id' => $v['project_id'] ? (int)$v['project_id'] : null, 'config' => json_decode((string)$v['config'], true)],
                DB::all('SELECT * FROM vt_saved_views WHERE user_id=? AND workspace_id=? ORDER BY name', [Auth::id(), $wid])),
        ];
    }

    public static function members(int $wid): array
    {
        $rows = DB::all('SELECT u.id,u.name,u.email,u.color,u.avatar,u.job_title,u.last_seen FROM vt_users u JOIN vt_workspace_members m ON m.user_id=u.id WHERE m.workspace_id=? AND u.active=1 ORDER BY u.name', [$wid]);
        $abs = \VT\Services\AbsenceService::currentlyAbsent(array_map(fn($u) => (int)$u['id'], $rows));
        return array_map(fn($u) => ['absent_until' => $abs[(int)$u['id']]['until'] ?? null, 'substitute_id' => $abs[(int)$u['id']]['substitute_id'] ?? null, 'id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'color' => $u['color'], 'avatar' => $u['avatar'] ? url('avatar/' . $u['id']) : null,
            'job_title' => $u['job_title'], 'online' => $u['last_seen'] && strtotime($u['last_seen']) > time() - 120],
            $rows);
    }

    public static function workload(Request $r, array $p): array
    {
        Access::workspace(Auth::id(), (int)$p['id']);
        $pid = $r->int('project_id');
        if ($pid) Access::project(Auth::id(), $pid);
        return \VT\Services\DistributionService::workload((int)$p['id'], $pid);
    }

    public static function distributionSuggest(Request $r, array $p): array
    {
        Access::workspace(Auth::id(), (int)$p['id']);
        $pid = $r->int('project_id');
        if ($pid) { $proj = Access::project(Auth::id(), $pid); if ((int)$proj['workspace_id'] !== (int)$p['id']) throw new HttpError(422, t('err.invalid'), 'validation'); }
        return \VT\Services\DistributionService::suggest((int)$p['id'], $pid, (bool)$r->int('rebalance', 0));
    }

    public static function membersIndex(Request $r, array $p): array
    {
        Access::workspace(Auth::id(), (int)$p['id']);
        return self::members((int)$p['id']);
    }

    /** Fügt ein bestehendes Konto hinzu oder lädt per E-Mail ein. */
    public static function addMember(Request $r, array $p): array
    {
        $uid = Auth::id();
        $w = Access::workspace($uid, (int)$p['id']);
        $email = mb_strtolower($r->str('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new HttpError(422, t('err.email_invalid'), 'validation');
        if (!Security::hit("invite:$uid", 30, 3600)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $u = DB::one('SELECT id,name FROM vt_users WHERE email=? AND active=1', [$email]);
        if ($u) {
            DB::exec('INSERT IGNORE INTO vt_workspace_members (workspace_id,user_id) VALUES (?,?)', [$w['id'], $u['id']]);
            Notifier::notify((int)$u['id'], 'workspace_added', t('notif.workspace_added', ['name' => $w['name']]), null, '/w/' . $w['id'], $uid);
            Activity::log((int)$w['id'], null, null, 'member.added', ['user' => $u['name']]);
            return ['status' => 'added', 'members' => self::members((int)$w['id'])];
        }
        Auth::createInvitation($email, $uid, (int)$w['id']);
        return ['status' => 'invited', 'members' => self::members((int)$w['id'])];
    }

    public static function removeMember(Request $r, array $p): array
    {
        $uid = Auth::id();
        $w = Access::workspace($uid, (int)$p['id']);
        $target = (int)$p['uid'];
        if ($target !== $uid && (int)$w['created_by'] !== $uid && !(int)Auth::user()['is_admin']) throw new HttpError(403, t('err.forbidden'), 'forbidden');
        if ((int)DB::val('SELECT COUNT(*) FROM vt_workspace_members WHERE workspace_id=?', [$w['id']]) <= 1) throw new HttpError(409, t('err.last_member'), 'conflict');
        DB::exec('DELETE FROM vt_workspace_members WHERE workspace_id=? AND user_id=?', [$w['id'], $target]);
        DB::exec('UPDATE vt_tasks SET assignee_id=NULL WHERE workspace_id=? AND assignee_id=?', [$w['id'], $target]);
        DB::exec('DELETE FROM vt_project_members WHERE user_id=? AND project_id IN (SELECT id FROM vt_projects WHERE workspace_id=?)', [$target, $w['id']]);
        Security::audit('workspace.member_remove', (string)$w['id'], ['user' => $target]);
        return self::members((int)$w['id']);
    }

    // ---- Stammdaten: Status, Labels, Felder

    public static function statusCreate(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $kind = in_array($r->str('kind'), ['open', 'active', 'done', 'archived'], true) ? $r->str('kind') : 'open';
        $pos = (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM vt_statuses WHERE workspace_id=?', [$w['id']]);
        $id = DB::insert('vt_statuses', ['workspace_id' => $w['id'], 'name' => mb_substr($name, 0, 80), 'color' => valid_color($r->str('color'), '#94a3b8'), 'kind' => $kind, 'position' => $pos]);
        return ['id' => $id];
    }

    public static function statusUpdate(Request $r, array $p): array
    {
        $s = self::status((int)$p['id']);
        $d = [];
        if ($r->input('name') !== null && trim($r->str('name')) !== '') $d['name'] = mb_substr(trim($r->str('name')), 0, 80);
        if ($r->input('color') !== null) $d['color'] = valid_color($r->str('color'), '#94a3b8');
        if ($r->input('kind') !== null && in_array($r->str('kind'), ['open', 'active', 'done', 'archived'], true)) $d['kind'] = $r->str('kind');
        if ($r->input('position') !== null) $d['position'] = (int)$r->input('position');
        DB::update('vt_statuses', $d, 'id=?', [$s['id']]);
        if (isset($d['kind'])) {
            DB::exec('UPDATE vt_tasks SET completed_at=IF(?,COALESCE(completed_at,?),NULL) WHERE status_id=?', [$d['kind'] === 'done' ? 1 : 0, now(), $s['id']]);
        }
        return ['ok' => true];
    }

    public static function statusReorder(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        foreach ((array)$r->input('order', []) as $i => $sid) DB::exec('UPDATE vt_statuses SET position=? WHERE id=? AND workspace_id=?', [$i, (int)$sid, $w['id']]);
        return ['ok' => true];
    }

    public static function statusDelete(Request $r, array $p): array
    {
        $s = self::status((int)$p['id']);
        if ((int)DB::val('SELECT COUNT(*) FROM vt_statuses WHERE workspace_id=?', [$s['workspace_id']]) <= 2) throw new HttpError(409, t('err.status_min'), 'conflict');
        $fallback = DB::val('SELECT id FROM vt_statuses WHERE workspace_id=? AND id<>? AND kind=? ORDER BY position LIMIT 1', [$s['workspace_id'], $s['id'], $s['kind']])
            ?? DB::val('SELECT id FROM vt_statuses WHERE workspace_id=? AND id<>? ORDER BY position LIMIT 1', [$s['workspace_id'], $s['id']]);
        DB::exec('UPDATE vt_tasks SET status_id=? WHERE status_id=?', [$fallback, $s['id']]);
        DB::exec('DELETE FROM vt_statuses WHERE id=?', [$s['id']]);
        return ['ok' => true];
    }

    private static function status(int $id): array
    {
        $s = DB::one('SELECT * FROM vt_statuses WHERE id=?', [$id]);
        if (!$s) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$s['workspace_id']);
        return $s;
    }

    public static function labelCreate(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $existing = DB::val('SELECT id FROM vt_labels WHERE workspace_id=? AND name=?', [$w['id'], $name]);
        if ($existing) return ['id' => (int)$existing];
        return ['id' => DB::insert('vt_labels', ['workspace_id' => $w['id'], 'name' => mb_substr($name, 0, 60), 'color' => valid_color($r->str('color'), '#64748b')])];
    }

    public static function labelUpdate(Request $r, array $p): array
    {
        $l = DB::one('SELECT * FROM vt_labels WHERE id=?', [(int)$p['id']]);
        if (!$l) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$l['workspace_id']);
        $d = [];
        if (trim($r->str('name')) !== '') $d['name'] = mb_substr(trim($r->str('name')), 0, 60);
        if ($r->input('color') !== null) $d['color'] = valid_color($r->str('color'), '#64748b');
        try {
            DB::update('vt_labels', $d, 'id=?', [$l['id']]);
        } catch (\PDOException) {
            throw new HttpError(409, t('err.label_exists'), 'conflict');
        }
        return ['ok' => true];
    }

    public static function labelDelete(Request $r, array $p): array
    {
        $l = DB::one('SELECT * FROM vt_labels WHERE id=?', [(int)$p['id']]);
        if (!$l) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$l['workspace_id']);
        DB::exec('DELETE FROM vt_labels WHERE id=?', [$l['id']]);
        return ['ok' => true];
    }

    public static function fieldCreate(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $type = in_array($r->str('type'), ['text', 'number', 'date', 'select', 'checkbox', 'url'], true) ? $r->str('type') : 'text';
        $opts = $type === 'select' ? array_values(array_filter(array_map(fn($o) => mb_substr(trim((string)$o), 0, 60), (array)$r->input('options', [])))) : null;
        $id = DB::insert('vt_custom_fields', ['workspace_id' => $w['id'], 'name' => mb_substr($name, 0, 80), 'type' => $type, 'options' => $opts ? json_encode($opts, JSON_UNESCAPED_UNICODE) : null,
            'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+1 FROM vt_custom_fields WHERE workspace_id=?', [$w['id']])]);
        return ['id' => $id];
    }

    public static function fieldDelete(Request $r, array $p): array
    {
        $f = DB::one('SELECT * FROM vt_custom_fields WHERE id=?', [(int)$p['id']]);
        if (!$f) throw new HttpError(404, t('err.not_found'), 'not_found');
        Access::workspace(Auth::id(), (int)$f['workspace_id']);
        DB::exec('DELETE FROM vt_custom_fields WHERE id=?', [$f['id']]);
        return ['ok' => true];
    }

    // ---- Aktivitäten

    public static function activities(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $limit = max(1, min(100, (int)$r->int('limit', 30)));
        $before = $r->int('before');
        $rows = DB::all('SELECT a.id,a.project_id,a.task_id,a.user_id,a.action,a.data,a.created_at,u.name AS user_name,u.color AS user_color,
              p.name AS project_name, t.title AS task_title FROM vt_activities a
              LEFT JOIN vt_users u ON u.id=a.user_id LEFT JOIN vt_projects p ON p.id=a.project_id LEFT JOIN vt_tasks t ON t.id=a.task_id
              WHERE a.workspace_id=? ' . ($before ? 'AND a.id<?' : '') . ' ORDER BY a.id DESC LIMIT ' . $limit, $before ? [$w['id'], $before] : [$w['id']]);
        return array_map(fn($a) => $a + ['data' => $a['data'] ? json_decode($a['data'], true) : null], $rows);
    }

    // ---- Gespeicherte Ansichten

    public static function viewCreate(Request $r, array $p): array
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        $cfg = $r->input('config');
        if (!is_array($cfg)) throw new HttpError(422, t('err.invalid'), 'validation');
        $pid = $r->int('project_id');
        if ($pid && !DB::val('SELECT 1 FROM vt_projects WHERE id=? AND workspace_id=?', [$pid, $w['id']])) $pid = null;
        $id = DB::insert('vt_saved_views', ['user_id' => Auth::id(), 'workspace_id' => $w['id'], 'project_id' => $pid, 'name' => mb_substr($name, 0, 80), 'config' => json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
        return ['id' => $id];
    }

    public static function viewDelete(Request $r, array $p): array
    {
        DB::exec('DELETE FROM vt_saved_views WHERE id=? AND user_id=?', [(int)$p['id'], Auth::id()]);
        return ['ok' => true];
    }
}
