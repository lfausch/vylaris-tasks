<?php
declare(strict_types=1);

namespace VT\Core;

/** Zentrale Textverwaltung (nur Deutsch). */
final class Lang
{
    private static array $m = [];

    public static function load(): void
    {
        self::$m = require APP_ROOT . '/app/lang/de.php';
    }

    public static function get(string $key, array $params = []): string
    {
        $s = self::$m[$key] ?? $key;
        foreach ($params as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
        return $s;
    }

    /** Alle Texte eines Präfixes für das Frontend. */
    public static function prefix(string $prefix): array
    {
        $o = [];
        foreach (self::$m as $k => $v) if (str_starts_with($k, $prefix)) $o[substr($k, strlen($prefix))] = $v;
        return $o;
    }
}
