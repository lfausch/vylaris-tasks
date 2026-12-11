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

    /** CSS-Variablen für das Theme. */
    public static function css(): string
    {
        $p = hex_to_rgb(valid_color(self::get('brand_primary'), self::DEFAULTS['brand_primary']));
        $s = hex_to_rgb(valid_color(self::get('brand_secondary'), self::DEFAULTS['brand_secondary']));
        $a = hex_to_rgb(valid_color(self::get('brand_accent'), self::DEFAULTS['brand_accent']));
        $bl = hex_to_rgb(valid_color(self::get('brand_bg_light'), self::DEFAULTS['brand_bg_light']));
        $bd = hex_to_rgb(valid_color(self::get('brand_bg_dark'), self::DEFAULTS['brand_bg_dark']));
        $r = ['sm' => '0.375rem', 'md' => '0.5rem', 'lg' => '0.75rem', 'xl' => '1rem'][self::get('brand_radius')] ?? '0.75rem';
        return ":root{--c-primary:$p;--c-secondary:$s;--c-accent:$a;--c-bg:$bl;--r:$r;}"
            . "html.dark{--c-bg:$bd;}";
    }
}
