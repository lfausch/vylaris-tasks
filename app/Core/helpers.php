<?php
declare(strict_types=1);

use VT\Core\{Config, Lang, Request};

function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Übersetzung aus der zentralen Textverwaltung (app/lang/de.php). */
function t(string $key, array $params = []): string
{
    return Lang::get($key, $params);
}

function base_path(): string
{
    static $b = null;
    if ($b === null) {
        $root = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $app = str_replace('\\', '/', APP_ROOT);
        if ($root !== '' && str_starts_with($app, $root)) {
            // Installationsverzeichnis relativ zum Document-Root (robust gegenüber SCRIPT_NAME-Eigenheiten)
            $b = rtrim(substr($app, strlen($root)), '/');
        } else {
            $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
            $b = rtrim(dirname($script), '/');
            if ($b === '.' || $b === '\\') $b = '';
        }
    }
    return $b;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function abs_url(string $path = ''): string
{
    $cfg = Config::get('base_url');
    if (!$cfg) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $cfg = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_path();
    }
    return rtrim((string)$cfg, '/') . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $f = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($f) ? substr((string)filemtime($f), -6) : '0';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function random_token(int $bytes = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function icon(string $name, string $cls = ''): string
{
    return '<i class="bx ' . e($name) . ' ' . e($cls) . '" aria-hidden="true"></i>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $s = '';
    foreach (array_slice($parts, 0, 2) as $p) $s .= mb_strtoupper(mb_substr($p, 0, 1));
    return $s ?: '?';
}

function hex_to_rgb(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    if (!preg_match('/^[0-9a-f]{6}/i', $hex)) return '99 102 241';
    return hexdec(substr($hex, 0, 2)) . ' ' . hexdec(substr($hex, 2, 2)) . ' ' . hexdec(substr($hex, 4, 2));
}

function valid_color(?string $c, string $fallback = '#6366f1'): string
{
    return ($c && preg_match('/^#[0-9a-fA-F]{6}$/', $c)) ? strtolower($c) : $fallback;
}

function valid_date(mixed $d): ?string
{
    if (!is_string($d) || $d === '') return null;
    $dt = DateTime::createFromFormat('Y-m-d', substr($d, 0, 10));
    return ($dt && $dt->format('Y-m-d') === substr($d, 0, 10)) ? $dt->format('Y-m-d') : null;
}

function human_size(int $b): string
{
    foreach (['B', 'KB', 'MB', 'GB'] as $i => $u) {
        if ($b < 1024 || $u === 'GB') return ($i === 0 ? $b : number_format($b, 1, ',', "'")) . ' ' . $u;
        $b /= 1024;
    }
    return '';
}
