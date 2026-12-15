<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, HttpError, Request, Security};
use VT\Services\Access;

final class UserController
{
    public static function shape(array $u, bool $self = false): array
    {
        $o = ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'color' => $u['color'], 'job_title' => $u['job_title'],
            'avatar' => $u['avatar'] ? url('avatar/' . $u['id']) : null, 'is_admin' => (bool)$u['is_admin']];
        if ($self) {
            $prefs = $u['prefs'] ? json_decode((string)$u['prefs'], true) : [];
            $o['prefs'] = is_array($prefs) ? $prefs : [];
        }
        return $o;
    }

    public static function me(Request $r): array
    {
        return self::shape(Auth::user(), true) + ['version' => \VT\Core\Config::version(), 'csrf' => Auth::apiKeyId() === null ? Auth::csrf() : null];
    }

    public static function updateMe(Request $r): array
    {
        $u = Auth::user();
        $d = [];
        if ($r->input('name') !== null) {
            if (trim($r->str('name')) === '') throw new HttpError(422, t('err.name_required'), 'validation');
            $d['name'] = mb_substr(trim($r->str('name')), 0, 120);
        }
        if ($r->input('job_title') !== null) $d['job_title'] = mb_substr(trim($r->str('job_title')), 0, 120) ?: null;
        if ($r->input('color') !== null) $d['color'] = valid_color($r->str('color'));
        if (is_array($r->input('prefs'))) {
            $cur = $u['prefs'] ? (json_decode((string)$u['prefs'], true) ?: []) : [];
            $allowed = ['theme', 'email', 'mute', 'dashboard', 'sidebar_collapsed', 'default_view', 'capacity_hours', 'email_mode'];
            if (isset($r->input('prefs')['capacity_hours'])) { $c = (int)$r->input('prefs')['capacity_hours']; $in_c = max(4, min(80, $c ?: 40)); $r->body['prefs']['capacity_hours'] = $in_c; }
            $in = array_intersect_key($r->input('prefs'), array_flip($allowed));
            if (isset($in['email_mode']) && !in_array($in['email_mode'], \VT\Services\Notifier::MODES, true)) unset($in['email_mode']);
            if (isset($in['theme']) && !in_array($in['theme'], ['default', 'light', 'dark', 'system'], true)) unset($in['theme']);
            $d['prefs'] = json_encode(array_merge($cur, $in), JSON_UNESCAPED_UNICODE);
        }
        DB::update('vt_users', $d, 'id=?', [$u['id']]);
        return self::shape(DB::one('SELECT * FROM vt_users WHERE id=?', [$u['id']]), true);
    }

    public static function avatar(Request $r): array
    {
        $u = Auth::user();
        if (empty($r->files['avatar'])) throw new HttpError(422, t('err.upload_failed'), 'validation');
        $f = Security::storeUpload($r->files['avatar'], 2 * 1048576, ['jpg', 'jpeg', 'png', 'webp']);
        if ($u['avatar']) @unlink(APP_ROOT . '/storage/uploads/' . $u['avatar']);
        DB::update('vt_users', ['avatar' => $f['stored_name']], 'id=?', [$u['id']]);
        return ['avatar' => url('avatar/' . $u['id'])];
    }

    /** Alle aktiven Benutzer der Installation (für @Mentions im globalen Chat). */
    public static function index(Request $r): array
    {
        $showBot = \VT\Services\AssistantService::enabled();
        $shared = $r->int('shared', 0) === 1;
        $me = Auth::id();
        return array_values(array_filter(array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['name'], 'color' => $u['color'], 'job_title' => $u['is_assistant'] ? \VT\Services\AssistantService::role() : $u['job_title'], 'is_assistant' => (bool)$u['is_assistant'], 'avatar' => $u['avatar'] ? url('avatar/' . $u['id']) : null, 'online' => $u['last_seen'] && strtotime($u['last_seen']) > time() - 120],
            DB::all('SELECT id,name,color,job_title,avatar,last_seen,is_assistant FROM vt_users WHERE active=1' . ($showBot ? ' OR is_assistant=1' : '') . ' ORDER BY name')),
            fn($u) => !$shared || ($u['id'] !== $me && !$u['is_assistant'] && \VT\Services\AbsenceService::shareWorkspace($me, $u['id']))));
    }

    // ---- Einladungen

    public static function invite(Request $r): array
    {
        $uid = Auth::id();
        if (!Security::hit("invite:$uid", 30, 3600)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $wid = $r->int('workspace_id');
        if ($wid) Access::workspace($uid, $wid);
        Auth::createInvitation($r->str('email'), $uid, $wid);
        return ['status' => 'invited'];
    }

    public static function invitations(Request $r): array
    {
        return DB::all('SELECT i.id,i.email,i.expires_at,i.created_at,i.workspace_id,w.name AS workspace_name FROM vt_invitations i LEFT JOIN vt_workspaces w ON w.id=i.workspace_id WHERE i.invited_by=? AND i.accepted_at IS NULL AND i.expires_at > ? ORDER BY i.id DESC', [Auth::id(), now()]);
    }

    public static function invitationDelete(Request $r, array $p): array
    {
        DB::exec('DELETE FROM vt_invitations WHERE id=? AND invited_by=? AND accepted_at IS NULL', [(int)$p['id'], Auth::id()]);
        return ['ok' => true];
    }

    // ---- API-Keys

    public static function keys(Request $r): array
    {
        return DB::all('SELECT id,name,prefix,last_used_at,revoked_at,created_at FROM vt_api_keys WHERE user_id=? ORDER BY id DESC', [Auth::id()]);
    }

    public static function keyCreate(Request $r): array
    {
        $uid = Auth::id();
        $name = trim($r->str('name'));
        if ($name === '') throw new HttpError(422, t('err.name_required'), 'validation');
        if ((int)DB::val('SELECT COUNT(*) FROM vt_api_keys WHERE user_id=? AND revoked_at IS NULL', [$uid]) >= 20) throw new HttpError(409, t('err.key_limit'), 'conflict');
        $secret = 'vt_' . random_token(30);
        $id = DB::insert('vt_api_keys', ['user_id' => $uid, 'name' => mb_substr($name, 0, 80), 'prefix' => substr($secret, 0, 11), 'key_hash' => hash('sha256', $secret)]);
        Security::audit('apikey.create', (string)$id, ['name' => $name]);
        return ['id' => $id, 'key' => $secret, 'prefix' => substr($secret, 0, 11), 'name' => $name]; // wird nur einmal angezeigt
    }

    public static function keyRevoke(Request $r, array $p): array
    {
        $n = DB::exec('UPDATE vt_api_keys SET revoked_at=? WHERE id=? AND user_id=? AND revoked_at IS NULL', [now(), (int)$p['id'], Auth::id()]);
        if ($n) Security::audit('apikey.revoke', (string)$p['id']);
        return ['revoked' => (bool)$n];
    }

    public static function keyLog(Request $r, array $p): array
    {
        if (!DB::val('SELECT 1 FROM vt_api_keys WHERE id=? AND user_id=?', [(int)$p['id'], Auth::id()])) throw new HttpError(404, t('err.not_found'), 'not_found');
        return DB::all('SELECT method,path,status,ip,created_at FROM vt_api_log WHERE key_id=? ORDER BY id DESC LIMIT 50', [(int)$p['id']]);
    }
}
