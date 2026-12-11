<?php
declare(strict_types=1);

namespace VT\Core;

/** Sitzungen, CSRF, Magic Links, Einladungen, API-Key-Authentifizierung. */
final class Auth
{
    public const LOGIN_TTL = 900;          // Magic Link: 15 Minuten
    public const INVITE_TTL = 604800;      // Einladung: 7 Tage
    private static ?array $user = null;
    private static ?int $apiKeyId = null;
    private static bool $started = false;

    public static function startSession(): void
    {
        if (self::$started) return;
        self::$started = true;
        $dir = APP_ROOT . '/storage/sessions';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        session_save_path($dir);
        session_name('vtsid');
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        session_set_cookie_params([
            'lifetime' => 0, 'path' => base_path() ?: '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', '1209600');
        session_start();
        if (isset($_SESSION['uid']) && (time() - ($_SESSION['t'] ?? 0)) > 1209600) self::logout();
    }

    public static function csrf(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = random_token(24);
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(Request $r): void
    {
        $tok = $r->header('X-CSRF-Token') ?: (string)($r->body['_csrf'] ?? '');
        self::startSession();
        if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $tok)) {
            throw new HttpError(419, t('err.csrf'), 'csrf');
        }
    }

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::$user ? (int)self::$user['id'] : null;
    }

    /** Führt $fn vorübergehend im Namen eines anderen (aktiven) Benutzers aus; Rechte und Zugriffsprüfungen bleiben unverändert. */
    public static function actAs(array $user, callable $fn): mixed
    {
        $prev = self::$user;
        $prevKey = self::$apiKeyId;
        self::$user = $user;
        self::$apiKeyId = null;
        try {
            return $fn();
        } finally {
            self::$user = $prev;
            self::$apiKeyId = $prevKey;
        }
    }

    public static function apiKeyId(): ?int
    {
        return self::$apiKeyId;
    }

    /** Authentifiziert per Session oder (für API) per Bearer-Token. */
    public static function resolve(Request $r): void
    {
        $h = $r->header('Authorization');
        if ($r->isApi() && preg_match('/^Bearer\s+(vt_[A-Za-z0-9_\-]+)$/', $h, $m)) {
            $hash = hash('sha256', $m[1]);
            $k = DB::one('SELECT k.id,k.user_id FROM vt_api_keys k WHERE k.key_hash=? AND k.revoked_at IS NULL', [$hash]);
            if (!$k) {
                if (!Security::hit('apibad:' . client_ip(), 20, 600, 900)) throw new HttpError(429, t('err.rate'), 'rate_limited');
                throw new HttpError(401, t('err.api_key_invalid'), 'invalid_api_key');
            }
            $u = DB::one('SELECT * FROM vt_users WHERE id=? AND active=1', [$k['user_id']]);
            if (!$u) throw new HttpError(401, t('err.api_key_invalid'), 'invalid_api_key');
            self::$user = $u;
            self::$apiKeyId = (int)$k['id'];
            return;
        }
        self::startSession();
        if (!empty($_SESSION['uid'])) {
            $u = DB::one('SELECT * FROM vt_users WHERE id=? AND active=1', [(int)$_SESSION['uid']]);
            if ($u) {
                self::$user = $u;
                if (!isset($_SESSION['seen']) || time() - $_SESSION['seen'] > 60) {
                    $_SESSION['seen'] = time();
                    DB::exec('UPDATE vt_users SET last_seen=? WHERE id=?', [now(), $u['id']]);
                }
            } else {
                self::logout();
            }
        }
    }

    public static function login(int $uid): void
    {
        self::startSession();
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['t'] = time();
        $_SESSION['csrf'] = random_token(24);
        self::$user = DB::one('SELECT * FROM vt_users WHERE id=?', [$uid]);
        DB::exec('UPDATE vt_users SET last_seen=? WHERE id=?', [now(), $uid]);
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
        self::$user = null;
    }

    /** Erzeugt einen Magic Link für eine existierende, aktive E-Mail-Adresse und versendet ihn. */
    public static function sendMagicLink(string $email): void
    {
        $u = DB::one('SELECT * FROM vt_users WHERE email=? AND active=1', [mb_strtolower($email)]);
        if (!$u) return; // keine Auskunft, ob das Konto existiert
        $token = random_token(32);
        DB::insert('vt_login_tokens', [
            'user_id' => $u['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + self::LOGIN_TTL),
            'ip' => client_ip(),
        ]);
        $link = abs_url('auth/verify?token=' . $token);
        Mailer::sendTemplate($u['email'], t('mail.login_subject', ['app' => Branding::name()]), 'login', [
            'name' => $u['name'], 'link' => $link, 'minutes' => (int)(self::LOGIN_TTL / 60),
        ]);
    }

    /** Löst einen Magic Link ein (einmalig, zeitlich begrenzt). */
    public static function consumeMagicLink(string $token): ?int
    {
        if (!preg_match('/^[A-Za-z0-9_\-]{20,80}$/', $token)) return null;
        $hash = hash('sha256', $token);
        return DB::tx(function () use ($hash) {
            $row = DB::one('SELECT * FROM vt_login_tokens WHERE token_hash=? FOR UPDATE', [$hash]);
            if (!$row || $row['used_at'] !== null || strtotime($row['expires_at']) < time()) return null;
            DB::exec('UPDATE vt_login_tokens SET used_at=? WHERE id=?', [now(), $row['id']]);
            return (int)$row['user_id'];
        });
    }

    public static function createInvitation(string $email, int $invitedBy, ?int $workspaceId = null): string
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new HttpError(422, t('err.email_invalid'), 'validation');
        if (DB::val('SELECT id FROM vt_users WHERE email=?', [$email])) throw new HttpError(409, t('err.user_exists'), 'conflict');
        DB::exec('DELETE FROM vt_invitations WHERE email=? AND accepted_at IS NULL', [$email]);
        $token = random_token(32);
        DB::insert('vt_invitations', [
            'email' => $email, 'token_hash' => hash('sha256', $token), 'invited_by' => $invitedBy,
            'workspace_id' => $workspaceId, 'expires_at' => date('Y-m-d H:i:s', time() + self::INVITE_TTL),
        ]);
        $inviter = DB::val('SELECT name FROM vt_users WHERE id=?', [$invitedBy]);
        Mailer::sendTemplate($email, t('mail.invite_subject', ['app' => Branding::name()]), 'invite', [
            'inviter' => $inviter, 'link' => abs_url('invite/' . $token), 'days' => (int)(self::INVITE_TTL / 86400),
        ]);
        Security::audit('invite.create', $email, ['workspace' => $workspaceId], $invitedBy);
        return $token;
    }

    public static function findInvitation(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_\-]{20,80}$/', $token)) return null;
        $inv = DB::one('SELECT * FROM vt_invitations WHERE token_hash=? AND accepted_at IS NULL AND expires_at > ?', [hash('sha256', $token), now()]);
        return $inv ?: null;
    }

    public static function acceptInvitation(array $inv, string $name): int
    {
        $colors = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];
        return DB::tx(function () use ($inv, $name, $colors) {
            $locked = DB::one('SELECT id FROM vt_invitations WHERE id=? AND accepted_at IS NULL FOR UPDATE', [$inv['id']]);
            if (!$locked) throw new HttpError(410, t('err.invite_invalid'), 'gone');
            $uid = DB::insert('vt_users', ['email' => $inv['email'], 'name' => mb_substr($name, 0, 120), 'color' => $colors[array_rand($colors)]]);
            DB::exec('UPDATE vt_invitations SET accepted_at=? WHERE id=?', [now(), $inv['id']]);
            if ($inv['workspace_id']) {
                DB::exec('INSERT IGNORE INTO vt_workspace_members (workspace_id,user_id) VALUES (?,?)', [$inv['workspace_id'], $uid]);
            }
            Security::audit('invite.accept', $inv['email'], [], $uid);
            return $uid;
        });
    }
}
