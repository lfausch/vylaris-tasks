<?php
declare(strict_types=1);

namespace VT\Core;

/** Konfiguration: statische Werte aus storage/config.php, dynamische Einstellungen aus vt_settings. */
final class Config
{
    private static array $file = [];
    private static ?array $settings = null;

    public static function load(): bool
    {
        $f = APP_ROOT . '/storage/config.php';
        if (!is_file($f)) return false;
        $c = require $f;
        self::$file = is_array($c) ? $c : [];
        return !empty(self::$file['installed']);
    }

    /** Nur für den Installer: Konfiguration vor dem Schreiben der Datei bereitstellen. */
    public static function inject(array $cfg): void
    {
        self::$file = $cfg;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$file[$key] ?? $default;
    }

    public static function file(): array
    {
        return self::$file;
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        if (self::$settings === null) {
            self::$settings = [];
            try {
                foreach (DB::all('SELECT `key`, `value` FROM vt_settings') as $r) self::$settings[$r['key']] = $r['value'];
            } catch (\Throwable) {
            }
        }
        return self::$settings[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        DB::q('INSERT INTO vt_settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$key, $value]);
        self::setting('');   // Einstellungen zuerst laden, damit der Zwischenspeicher vollständig bleibt
        self::$settings[$key] = $value;
    }

    public static function setMany(array $kv): void
    {
        foreach ($kv as $k => $v) self::set((string)$k, $v === null ? null : (string)$v);
    }

    public static function version(): string
    {
        $f = APP_ROOT . '/VERSION';
        return is_file($f) ? trim((string)file_get_contents($f)) : '0.0.0';
    }

    public static function cronSecret(): string
    {
        return (string)self::setting('cron_secret', '');
    }
}
