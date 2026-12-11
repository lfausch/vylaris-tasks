<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, Branding, Config, DB, HttpError, Lang, Request, View};
use VT\Services\{Access, TaskService};

final class PageController
{
    private static function render(string $view, array $vars = []): never
    {
        $uid = Auth::id();
        $vars['me'] = UserController::shape(Auth::user(), true);
        $vars['workspaces'] = WorkspaceController::index(new Request());
        $vars['boot'] = ($vars['boot'] ?? []) + ['me' => $vars['me'], 'workspaces' => $vars['workspaces'], 'csrf' => Auth::csrf(), 'base' => base_path(), 'version' => Config::version()];
        View::page($view, $vars);
    }

    public static function dashboard(Request $r): void
    {
        self::render('dashboard', ['title' => t('nav.dashboard'), 'nav' => 'dashboard']);
    }

    public static function myTasks(Request $r): void
    {
        self::render('mytasks', ['title' => t('nav.my_tasks'), 'nav' => 'mytasks']);
    }

    public static function workspace(Request $r, array $p): void
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        self::render('workspace', ['title' => $w['name'], 'nav' => 'ws' . $w['id'], 'wid' => (int)$w['id'], 'boot' => ['wid' => (int)$w['id']]]);
    }

    public static function workspaceTasks(Request $r, array $p): void
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        self::render('wstasks', ['title' => $w['name'] . ' · ' . t('nav.tasks'), 'nav' => 'ws' . $w['id'], 'wid' => (int)$w['id'], 'boot' => ['wid' => (int)$w['id']]]);
    }

    public static function workspaceTeam(Request $r, array $p): void
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        self::render('team', ['title' => $w['name'] . ' · ' . t('nav.team'), 'nav' => 'ws' . $w['id'], 'wid' => (int)$w['id'], 'boot' => ['wid' => (int)$w['id']]]);
    }

    public static function workspaceSettings(Request $r, array $p): void
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        self::render('wssettings', ['title' => $w['name'] . ' · ' . t('nav.settings'), 'nav' => 'ws' . $w['id'], 'wid' => (int)$w['id'], 'boot' => ['wid' => (int)$w['id']]]);
    }

    public static function workspaceChat(Request $r, array $p): void
    {
        $w = Access::workspace(Auth::id(), (int)$p['id']);
        $cid = (int)DB::val("SELECT id FROM vt_channels WHERE type='workspace' AND workspace_id=?", [$w['id']]);
        if (!$cid) $cid = DB::insert('vt_channels', ['type' => 'workspace', 'workspace_id' => $w['id']]);
        self::render('chat', ['title' => $w['name'] . ' · ' . t('nav.chat'), 'nav' => 'chat', 'boot' => ['channel' => $cid, 'wid' => (int)$w['id']]]);
    }

    public static function globalChat(Request $r): void
    {
        self::render('chat', ['title' => t('chat.global'), 'nav' => 'chat', 'boot' => ['channel' => ChatController::globalChannelId()]]);
    }

    public static function assistant(Request $r): void
    {
        if (!\VT\Services\AssistantService::enabled()) throw new HttpError(404, t('err.not_found'), 'not_found');
        $c = \VT\Services\AssistantService::channelFor(Auth::id());
        self::render('chat', ['title' => \VT\Services\AssistantService::name(), 'nav' => 'assistant', 'boot' => ['channel' => (int)$c['id']]]);
    }

    public static function project(Request $r, array $p): void
    {
        $proj = Access::project(Auth::id(), (int)$p['pid']);
        if ((int)$proj['workspace_id'] !== (int)$p['id']) throw new HttpError(404, t('err.not_found'), 'not_found');
        self::render('project', ['title' => $proj['name'], 'nav' => 'ws' . $proj['workspace_id'], 'wid' => (int)$proj['workspace_id'], 'boot' => ['wid' => (int)$proj['workspace_id'], 'pid' => (int)$proj['id'], 'task' => $r->int('task'), 'tab' => $r->str('tab')]]);
    }

    public static function absences(Request $r): void
    {
        self::render('absences', ['title' => t('nav.absences'), 'nav' => 'absences']);
    }

    public static function notifications(Request $r): void
    {
        self::render('notifications', ['title' => t('nav.notifications'), 'nav' => 'notifications']);
    }

    public static function inbox(Request $r): void
    {
        self::render('inbox', ['title' => t('nav.inbox'), 'nav' => 'inbox']);
    }

    public static function settings(Request $r): void
    {
        self::render('settings', ['title' => t('nav.settings'), 'nav' => 'settings', 'boot' => ['tab' => $r->str('tab', 'profile'), 'is_admin' => (bool)Auth::user()['is_admin']]]);
    }

    // ---- Dateien

    private static function sendFile(string $path, string $mime, string $cache = 'private, max-age=86400'): never
    {
        if (!is_file($path)) throw new HttpError(404, t('err.not_found'), 'not_found');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: ' . $cache);
        readfile($path);
        exit;
    }

    public static function apiDocs(Request $r): void
    {
        self::render('apidocs', ['title' => t('apidocs.title'), 'nav' => 'settings', 'boot' => []]);
    }

    public static function brandFile(Request $r, array $p): void
    {
        $f = basename($p['file']);
        $allowed = array_filter([Branding::get('brand_logo'), Branding::get('brand_logo_dark'), Branding::get('brand_login_logo'), Branding::get('brand_favicon')]);
        if (!in_array($f, $allowed, true)) throw new HttpError(404, t('err.not_found'), 'not_found');
        $path = APP_ROOT . '/storage/uploads/brand/' . $f;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon'][$ext] ?? 'application/octet-stream';
        self::sendFile($path, $mime, 'public, max-age=3600');
    }

    public static function avatar(Request $r, array $p): void
    {
        $f = DB::val('SELECT avatar FROM vt_users WHERE id=? AND active=1', [(int)$p['id']]);
        if (!$f) throw new HttpError(404, t('err.not_found'), 'not_found');
        $path = APP_ROOT . '/storage/uploads/' . $f;
        self::sendFile($path, (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'image/png');
    }

    public static function projectImage(Request $r, array $p): void
    {
        $proj = Access::project(Auth::id(), (int)$p['id']);
        if (!$proj['image']) throw new HttpError(404, t('err.not_found'), 'not_found');
        $path = APP_ROOT . '/storage/uploads/' . $proj['image'];
        self::sendFile($path, (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'image/png');
    }

    // ---- Dashboard-Daten

    public static function dashboardData(Request $r): array
    {
        $uid = Auth::id();
        $ws = Access::workspaceIds($uid);
        $today = date('Y-m-d');
        $week = date('Y-m-d', strtotime('+7 days'));
        $out = ['open' => 0, 'overdue' => [], 'today' => [], 'week' => [], 'projects' => [], 'activities' => [], 'stats' => [], 'recent_done' => []];
        if (!$ws) return $out;
        $mine = TaskService::myTasks($uid, ['open' => 1]);
        $out['open'] = count($mine);
        foreach ($mine as $t) {
            if ($t['due_date'] && $t['due_date'] < $today) $out['overdue'][] = $t;
            elseif ($t['due_date'] === $today) $out['today'][] = $t;
            elseif ($t['due_date'] && $t['due_date'] <= $week) $out['week'][] = $t;
        }
        $out['overdue'] = array_slice($out['overdue'], 0, 30);
        $rows = DB::all("SELECT p.*, w.name AS workspace_name FROM vt_projects p JOIN vt_workspaces w ON w.id=p.workspace_id WHERE p.workspace_id IN (" . DB::in($ws) . ") AND p.status IN ('active','planned') ORDER BY p.updated_at DESC LIMIT 8", $ws);
        $out['projects'] = array_map(fn($p) => $p + ['workspace_name' => DB::val('SELECT name FROM vt_workspaces WHERE id=?', [$p['workspace_id']])], ProjectController::withStats($rows));
        $wsNames = array_column(DB::all('SELECT id,name FROM vt_workspaces WHERE id IN (' . DB::in($ws) . ')', $ws), 'name', 'id');
        foreach ($out['projects'] as &$p) $p['workspace_name'] = $wsNames[$p['workspace_id']] ?? '';
        unset($p);
        $act = DB::all('SELECT a.id,a.workspace_id,a.project_id,a.task_id,a.user_id,a.action,a.data,a.created_at,u.name AS user_name,u.color AS user_color,p.name AS project_name,t.title AS task_title
            FROM vt_activities a LEFT JOIN vt_users u ON u.id=a.user_id LEFT JOIN vt_projects p ON p.id=a.project_id LEFT JOIN vt_tasks t ON t.id=a.task_id
            WHERE a.workspace_id IN (' . DB::in($ws) . ') ORDER BY a.id DESC LIMIT 15', $ws);
        $out['activities'] = array_map(fn($a) => $a + ['data' => $a['data'] ? json_decode($a['data'], true) : null], $act);
        // Statistik: erledigte Aufgaben der letzten 7 Tage + erfasste Zeit
        $days = [];
        for ($i = 6; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = 0;
        foreach (DB::all('SELECT DATE(completed_at) d, COUNT(*) n FROM vt_tasks WHERE assignee_id=? AND completed_at >= ? GROUP BY DATE(completed_at)', [$uid, date('Y-m-d', strtotime('-6 days'))]) as $x) if (isset($days[$x['d']])) $days[$x['d']] = (int)$x['n'];
        $out['stats'] = [
            'done_by_day' => $days,
            'minutes_week' => (int)DB::val('SELECT COALESCE(SUM(minutes),0) FROM vt_time_entries WHERE user_id=? AND started_at >= ?', [$uid, date('Y-m-d', strtotime('monday this week'))]),
            'done_total' => (int)DB::val('SELECT COUNT(*) FROM vt_tasks WHERE assignee_id=? AND completed_at IS NOT NULL', [$uid]),
            'drafts' => (int)DB::val("SELECT COUNT(*) FROM vt_task_drafts WHERE owner_id=? AND status='pending'", [$uid]),
        ];
        return $out;
    }
}
