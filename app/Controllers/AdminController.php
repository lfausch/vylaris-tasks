<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, Branding, Config, Crypto, DB, HttpError, Mailer, Request, Security};
use VT\Services\{Access, AssistantService, CronService, MailAiService, Updater};

/** Systemeinstellungen – nur für das Hauptkonto (erster Benutzer bzw. von diesem ernannte Administratoren). */
final class AdminController
{
    private static function admin(): void
    {
        Access::admin(Auth::user());
    }

    public static function settings(Request $r): array
    {
        self::admin();
        $cron = abs_url('cron');
        return [
            'branding' => Branding::all() + ['logo_url' => Branding::fileUrl('brand_logo'), 'logo_dark_url' => Branding::fileUrl('brand_logo_dark'), 'login_logo_url' => Branding::fileUrl('brand_login_logo'), 'favicon_url' => Branding::fileUrl('brand_favicon')],
            'smtp' => [
                'host' => Config::setting('smtp_host', ''), 'port' => (int)Config::setting('smtp_port', '587'), 'enc' => Config::setting('smtp_enc', 'tls'), 'user' => Config::setting('smtp_user', ''),
                'has_pass' => (string)Config::setting('smtp_pass', '') !== '', 'from' => Config::setting('smtp_from', ''), 'from_name' => Config::setting('smtp_from_name', ''),
            ],
            'ai' => ['enabled' => Config::setting('ai_enabled', '0') === '1', 'endpoint' => Config::setting('ai_endpoint', ''), 'model' => Config::setting('ai_model', ''), 'has_key' => (string)Config::setting('ai_key', '') !== ''],
            'assistant' => ['enabled' => Config::setting('assistant_enabled', '1') === '1', 'listen' => AssistantService::listening(), 'name' => AssistantService::name(), 'gender' => AssistantService::gender(), 'mode' => AssistantService::mode(), 'instructions' => (string)Config::setting('assistant_instructions', ''), 'ready' => AssistantService::enabled()],
            'system' => ['lazy_cron' => Config::setting('lazy_cron', '1') === '1', 'version' => Config::version(), 'php' => PHP_VERSION, 'base_url' => abs_url(''), 'repo' => Updater::repo()],
            'cron' => ['secret_set' => Config::cronSecret() !== '', 'base' => $cron . '/', 'secret' => Config::cronSecret(), 'jobs' => CronService::status()],
        ];
    }

    private static function brandUpdate(array $in): void
    {
        $kv = [];
        foreach (['brand_name', 'brand_footer', 'brand_mail_sender', 'brand_mail_footer'] as $k) if (array_key_exists($k, $in)) $kv[$k] = mb_substr(trim((string)$in[$k]), 0, 300);
        if (isset($kv['brand_name']) && $kv['brand_name'] === '') throw new HttpError(422, t('err.name_required'), 'validation');
        foreach (['brand_primary', 'brand_secondary', 'brand_accent', 'brand_bg_light', 'brand_bg_dark'] as $k) if (array_key_exists($k, $in)) $kv[$k] = valid_color((string)$in[$k], Branding::DEFAULTS[$k]);
        if (isset($in['brand_theme']) && in_array($in['brand_theme'], ['light', 'dark', 'system'], true)) $kv['brand_theme'] = $in['brand_theme'];
        if (isset($in['brand_radius']) && in_array($in['brand_radius'], ['sm', 'md', 'lg', 'xl'], true)) $kv['brand_radius'] = $in['brand_radius'];
        Config::setMany($kv);
    }

    public static function saveSettings(Request $r): array
    {
        self::admin();
        $in = $r->body;
        $audit = [];
        if (isset($in['branding']) && is_array($in['branding'])) { self::brandUpdate($in['branding']); $audit[] = 'branding'; }
        if (isset($in['smtp']) && is_array($in['smtp'])) {
            $s = $in['smtp'];
            $kv = [];
            if (isset($s['host'])) {
                $host = trim((string)$s['host']);
                if ($host !== '' && !preg_match('/^[A-Za-z0-9.\-]+$/', $host)) throw new HttpError(422, t('err.invalid'), 'validation');
                $kv['smtp_host'] = $host;
            }
            if (isset($s['port'])) $kv['smtp_port'] = (string)max(1, min(65535, (int)$s['port']));
            if (isset($s['enc']) && in_array($s['enc'], ['ssl', 'tls', 'none'], true)) $kv['smtp_enc'] = $s['enc'];
            if (isset($s['user'])) $kv['smtp_user'] = mb_substr(trim((string)$s['user']), 0, 190);
            if (!empty($s['pass'])) $kv['smtp_pass'] = Crypto::encrypt((string)$s['pass']);
            if (isset($s['from'])) {
                if ($s['from'] !== '' && !filter_var($s['from'], FILTER_VALIDATE_EMAIL)) throw new HttpError(422, t('err.email_invalid'), 'validation');
                $kv['smtp_from'] = trim((string)$s['from']);
            }
            if (isset($s['from_name'])) $kv['smtp_from_name'] = mb_substr(trim((string)$s['from_name']), 0, 120);
            Config::setMany($kv);
            $audit[] = 'smtp';
        }
        if (isset($in['ai']) && is_array($in['ai'])) {
            $a = $in['ai'];
            $kv = [];
            if (isset($a['enabled'])) $kv['ai_enabled'] = $a['enabled'] ? '1' : '0';
            if (isset($a['endpoint'])) {
                $e = trim((string)$a['endpoint']);
                if ($e !== '' && !preg_match('#^https://#i', $e) && !preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/#i', $e)) throw new HttpError(422, t('err.ai_endpoint'), 'validation');
                $kv['ai_endpoint'] = $e;
            }
            if (isset($a['model'])) $kv['ai_model'] = mb_substr(trim((string)$a['model']), 0, 120);
            if (!empty($a['key'])) $kv['ai_key'] = Crypto::encrypt((string)$a['key']);
            Config::setMany($kv);
            $audit[] = 'ai';
        }
        if (isset($in['assistant']) && is_array($in['assistant'])) {
            $a = $in['assistant'];
            $kv = [];
            if (isset($a['enabled'])) $kv['assistant_enabled'] = $a['enabled'] ? '1' : '0';
            if (isset($a['listen'])) $kv['assistant_listen'] = $a['listen'] ? '1' : '0';
            if (isset($a['name'])) {
                $n = trim(preg_replace('/[\x00-\x1f<>\[\]|]/u', '', (string)$a['name']) ?? '');
                $kv['assistant_name'] = mb_substr($n !== '' ? $n : 'Andrea', 0, 40);
            }
            if (isset($a['gender']) && in_array($a['gender'], ['m', 'f', 'd'], true)) $kv['assistant_gender'] = $a['gender'];
            if (isset($a['mode']) && in_array($a['mode'], ['direct', 'confirm'], true)) $kv['assistant_mode'] = $a['mode'];
            if (isset($a['instructions'])) $kv['assistant_instructions'] = mb_substr(trim((string)$a['instructions']), 0, 2000);
            Config::setMany($kv);
            AssistantService::syncName();
            $audit[] = 'assistant';
        }
        if (isset($in['system']['lazy_cron'])) { Config::set('lazy_cron', $in['system']['lazy_cron'] ? '1' : '0'); $audit[] = 'system'; }
        Security::audit('settings.save', implode(',', $audit));
        return self::settings($r);
    }

    public static function brandingUpload(Request $r, array $p): array
    {
        self::admin();
        $map = ['logo' => 'brand_logo', 'logo_dark' => 'brand_logo_dark', 'login_logo' => 'brand_login_logo', 'favicon' => 'brand_favicon'];
        if (!isset($map[$p['kind']])) throw new HttpError(404, t('err.not_found'), 'not_found');
        if ($r->input('remove')) {
            self::removeBrandFile($map[$p['kind']]);
            Config::set($map[$p['kind']], '');
            return self::settings($r);
        }
        if (empty($r->files['file'])) throw new HttpError(422, t('err.upload_failed'), 'validation');
        $f = Security::storeUpload($r->files['file'], 2 * 1048576, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico']);
        $dir = APP_ROOT . '/storage/uploads/brand';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $ext = strtolower(pathinfo($f['filename'], PATHINFO_EXTENSION));
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        rename(APP_ROOT . '/storage/uploads/' . $f['stored_name'], "$dir/$name");
        self::removeBrandFile($map[$p['kind']]);
        Config::set($map[$p['kind']], $name);
        Security::audit('branding.upload', $p['kind']);
        return self::settings($r);
    }

    private static function removeBrandFile(string $key): void
    {
        $old = Branding::get($key);
        if ($old) @unlink(APP_ROOT . '/storage/uploads/brand/' . basename($old));
    }

    public static function smtpTest(Request $r): array
    {
        self::admin();
        if (!Security::hit('smtptest:' . Auth::id(), 10, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $to = $r->str('to') ?: Auth::user()['email'];
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new HttpError(422, t('err.email_invalid'), 'validation');
        // Testen mit den im Formular eingegebenen Werten (Passwort ggf. gespeichert)
        $cfg = Mailer::config();
        $in = is_array($r->input('smtp')) ? $r->input('smtp') : [];
        foreach (['host', 'user', 'from', 'from_name', 'enc'] as $k) if (isset($in[$k]) && $in[$k] !== '') $cfg[$k] = (string)$in[$k];
        if (!empty($in['port'])) $cfg['port'] = (int)$in['port'];
        if (!empty($in['pass'])) $cfg['pass'] = (string)$in['pass'];
        try {
            $subject = t('mail.test_subject', ['app' => Branding::name()]);
            $html = \VT\Core\View::renderMail('test', $subject, ['name' => Auth::user()['name']]);
            Mailer::send($to, $subject, $html, strip_tags($html), $cfg);
        } catch (\Throwable $e) {
            throw new HttpError(422, $e->getMessage(), 'smtp_failed', ['log' => Mailer::$lastLog]);
        }
        return ['sent' => true, 'to' => $to];
    }

    public static function aiTest(Request $r): array
    {
        self::admin();
        if (!Security::hit('aitest:' . Auth::id(), 10, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        try {
            $out = MailAiService::chat('Antworte mit dem einzelnen Wort: OK', 'Test');
        } catch (\Throwable $e) {
            throw new HttpError(422, $e->getMessage(), 'ai_failed');
        }
        return ['ok' => true, 'reply' => mb_substr($out, 0, 100)];
    }

    public static function audit(Request $r): array
    {
        self::admin();
        return DB::all('SELECT a.id,a.action,a.target,a.data,a.ip,a.created_at,u.name AS user_name FROM vt_audit_log a LEFT JOIN vt_users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT ' . max(1, min(200, (int)$r->int('limit', 100))));
    }

    public static function users(Request $r): array
    {
        self::admin();
        return array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'is_admin' => (bool)$u['is_admin'], 'active' => (bool)$u['active'], 'last_seen' => $u['last_seen'], 'created_at' => $u['created_at']],
            DB::all('SELECT id,name,email,is_admin,active,last_seen,created_at FROM vt_users WHERE is_assistant=0 ORDER BY name'));
    }

    public static function userUpdate(Request $r, array $p): array
    {
        self::admin();
        $id = (int)$p['id'];
        if ($id === Auth::id()) throw new HttpError(409, t('err.self_edit'), 'conflict');
        $d = [];
        if ($r->input('active') !== null) $d['active'] = (int)(bool)$r->input('active');
        if ($r->input('is_admin') !== null) $d['is_admin'] = (int)(bool)$r->input('is_admin');
        if (!DB::val('SELECT 1 FROM vt_users WHERE id=? AND is_assistant=0', [$id])) throw new HttpError(404, t('err.not_found'), 'not_found');
        DB::update('vt_users', $d, 'id=?', [$id]);
        if (isset($d['active']) && !$d['active']) DB::exec('UPDATE vt_api_keys SET revoked_at=? WHERE user_id=? AND revoked_at IS NULL', [now(), $id]);
        Security::audit('user.update', (string)$id, $d);
        return ['ok' => true];
    }

    public static function cronRotate(Request $r): array
    {
        self::admin();
        Config::set('cron_secret', random_token(32));
        Security::audit('cron.rotate');
        return self::settings($r)['cron'];
    }

    public static function updateCheck(Request $r): array
    {
        self::admin();
        return Updater::check((bool)$r->input('force')) + ['backups' => Updater::backups()];
    }

    public static function updateChannel(Request $r): array
    {
        self::admin();
        $c = (string)$r->input('channel');
        if (!in_array($c, Updater::CHANNELS, true)) throw new HttpError(422, t('err.update_channel'), 'invalid_channel');
        if ($c !== Updater::channel()) {
            Updater::setChannel($c);
            Security::audit('update.channel', $c);
        }
        return Updater::check(true) + ['backups' => Updater::backups()];
    }

    public static function updateRun(Request $r): array
    {
        self::admin();
        if (!Security::hit('update:' . Auth::id(), 5, 600)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        try {
            return Updater::run();
        } catch (\Throwable $e) {
            throw new HttpError(500, $e->getMessage(), 'update_failed');
        }
    }

    public static function updateRollback(Request $r): array
    {
        self::admin();
        try {
            return ['restored' => Updater::rollbackLatest()];
        } catch (\Throwable $e) {
            throw new HttpError(500, $e->getMessage(), 'rollback_failed');
        }
    }
}
