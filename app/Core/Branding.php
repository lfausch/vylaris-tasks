<?php
declare(strict_types=1);

namespace VT\Core;

/** Whitelabel: alle Markenwerte kommen dynamisch aus vt_settings. */
final class Branding
{
    public const DEFAULTS = [
        'brand_name' => 'Aufgabenplattform',
        'brand_primary' => '#6366f1',
        'brand_secondary' => '#0f172a',
        'brand_accent' => '#f59e0b',
        'brand_bg_light' => '#f6f7fb',
        'brand_bg_dark' => '#0b0f19',
        'brand_theme' => 'system', // light | dark | system
        'brand_footer' => '',
        'brand_mail_sender' => '',
        'brand_mail_footer' => '',
        'brand_logo' => '',
        'brand_logo_dark' => '',
        'brand_login_logo' => '',
        'brand_favicon' => '',
        'brand_radius' => 'lg', // sm | md | lg | xl
    ];

    public static function get(string $key): string
    {
        return (string)Config::setting($key, self::DEFAULTS[$key] ?? '');
    }

    public static function name(): string
    {
        return self::get('brand_name') ?: self::DEFAULTS['brand_name'];
    }

    public static function all(): array
    {
        $o = [];
        foreach (self::DEFAULTS as $k => $_) $o[$k] = self::get($k);
        return $o;
    }

    public static function fileUrl(string $key): string
    {
        $f = self::get($key);
        return $f ? url('brand/' . rawurlencode($f)) : '';
    }

    private static function lum(array $c): float
    {
        $f = fn($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        return 0.2126 * $f($c[0]) + 0.7152 * $f($c[1]) + 0.0722 * $f($c[2]);
    }

    private static function contrast(array $a, array $b): float
    {
        $l1 = self::lum($a); $l2 = self::lum($b);
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    /** Mischt $c zum Faktor $t mit $to (0 = unverändert, 1 = ganz $to). */
    private static function mix(array $c, array $to, float $t): array
    {
        return array_map(fn($i) => (int)round($c[$i] + ($to[$i] - $c[$i]) * $t), [0, 1, 2]);
    }

    /** Verdunkelt (oder hellt auf) $c schrittweise, bis das Kontrastverhältnis zu $bg mindestens $min beträgt. */
    public static function ensureContrast(array $c, array $bg, float $min = 4.7): array
    {
        $to = self::lum($bg) > 0.4 ? [0, 0, 0] : [255, 255, 255];
        for ($i = 0; $i < 40 && self::contrast($c, $bg) < $min; $i++) $c = self::mix($c, $to, 0.05);
        return $c;
    }

    /** CSS-Variablen für das Theme. */
    public static function css(): string
    {
        $p = hex_to_rgb(valid_color(self::get('brand_primary'), self::DEFAULTS['brand_primary']));
        $s = hex_to_rgb(valid_color(self::get('brand_secondary'), self::DEFAULTS['brand_secondary']));
        $a = hex_to_rgb(valid_color(self::get('brand_accent'), self::DEFAULTS['brand_accent']));
        $bl = hex_to_rgb(valid_color(self::get('brand_bg_light'), self::DEFAULTS['brand_bg_light']));
        $bd = hex_to_rgb(valid_color(self::get('brand_bg_dark'), self::DEFAULTS['brand_bg_dark']));
        $r = ['sm' => '0.375rem', 'md' => '0.5rem', 'lg' => '0.75rem', 'xl' => '1rem'][self::get('brand_radius')] ?? '0.75rem';
        $pr = array_map('intval', explode(' ', $p));
        $strong = implode(' ', self::ensureContrast($pr, [255, 255, 255]));            // Fläche mit weisser Schrift
        $ink = implode(' ', self::ensureContrast($pr, self::mix($pr, [255, 255, 255], 0.78), 4.8));       // Schrift auf heller Fläche/Tönung
        $inkDark = implode(' ', self::ensureContrast($pr, self::mix($pr, [11, 15, 25], 0.82)));      // Schrift auf dunkler Fläche
        return ":root{--c-primary:$p;--c-primary-strong:$strong;--c-primary-ink:$ink;--c-secondary:$s;--c-accent:$a;--c-bg:$bl;--r:$r;}"
            . "html.dark{--c-bg:$bd;--c-primary-ink:$inkDark;}";
    }
}
