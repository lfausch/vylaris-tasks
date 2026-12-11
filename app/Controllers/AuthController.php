<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, HttpError, Request, Security, View};

final class AuthController
{
    private static function safeRedirect(?string $p): string
    {
        $p = (string)$p;
        return ($p !== '' && $p[0] === '/' && !str_starts_with($p, '//') && !str_contains($p, '\\') && !str_contains($p, "\n")) ? url(ltrim($p, '/')) : url('');
    }

    public static function loginForm(Request $r): void
    {
        if (Auth::user()) {
            header('Location: ' . url(''));
            exit;
        }
        View::page('login', ['sent' => false, 'error' => null, 'email' => ''], 'auth');
    }

    public static function loginSubmit(Request $r): void
    {
        $email = mb_strtolower($r->str('email'));
        $ip = client_ip();
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            View::page('login', ['sent' => false, 'error' => t('err.email_invalid'), 'email' => $email], 'auth');
        }
        // Brute-Force-/Missbrauchsschutz: pro IP und pro Adresse
        if (!Security::hit("login:ip:$ip", 10, 900, 900) || !Security::hit('login:mail:' . hash('sha256', $email), 5, 900, 900)) {
            View::page('login', ['sent' => false, 'error' => t('err.rate'), 'email' => $email], 'auth');
        }
        try {
            Auth::sendMagicLink($email);
        } catch (\Throwable $e) {
            error_log('Magic Link: ' . $e->getMessage());
        }
        View::page('login', ['sent' => true, 'error' => null, 'email' => $email], 'auth');
    }

    /** E-Mail-Programme rufen Links oft automatisch ab: die Anmeldung wird deshalb erst per Klick (POST) bestätigt. */
    public static function verify(Request $r): void
    {
        $token = $r->str('token');
        $valid = preg_match('/^[A-Za-z0-9_\-]{20,80}$/', $token)
            && DB::val('SELECT 1 FROM vt_login_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), now()]);
        View::page('verify', ['token' => $token, 'valid' => (bool)$valid], 'auth');
    }

    public static function verifyConfirm(Request $r): void
    {
        $ip = client_ip();
        if (!Security::hit("verify:$ip", 20, 900, 900)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $uid = Auth::consumeMagicLink($r->str('token'));
        if (!$uid) View::page('verify', ['token' => '', 'valid' => false], 'auth');
        $after = $_SESSION['after_login'] ?? '/';
        Auth::login($uid);
        Security::audit('login', null, [], $uid);
        header('Location: ' . self::safeRedirect($after));
        exit;
    }

    public static function logout(Request $r): void
    {
        Security::audit('logout');
        Auth::logout();
        header('Location: ' . url('login'));
        exit;
    }

    public static function inviteForm(Request $r, array $p): void
    {
        $inv = Auth::findInvitation($p['token']);
        View::page('invite', ['inv' => $inv, 'token' => $p['token'], 'error' => null], 'auth');
    }

    public static function inviteAccept(Request $r, array $p): void
    {
        $inv = Auth::findInvitation($p['token']);
        if (!$inv) View::page('invite', ['inv' => null, 'token' => $p['token'], 'error' => null], 'auth');
        if (!Security::hit('invite-accept:' . client_ip(), 10, 900, 900)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $name = trim($r->str('name'));
        if (mb_strlen($name) < 2) View::page('invite', ['inv' => $inv, 'token' => $p['token'], 'error' => t('err.name_required')], 'auth');
        $uid = Auth::acceptInvitation($inv, $name);
        Auth::login($uid);
        header('Location: ' . url(''));
        exit;
    }
}
