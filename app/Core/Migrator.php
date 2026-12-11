<?php
declare(strict_types=1);

namespace VT\Core;

/** Versionierte Datenbankmigrationen (database/migrations/NNN_name.sql). */
final class Migrator
{
    public static function pending(): array
    {
        $dir = APP_ROOT . '/database/migrations';
        $files = glob($dir . '/*.sql') ?: [];
        sort($files);
        $applied = [];
        try {
            $applied = DB::col('SELECT name FROM vt_migrations');
        } catch (\Throwable) {
        }
        return array_values(array_filter($files, fn($f) => !in_array(basename($f), $applied, true)));
    }

    /** @return string[] angewendete Migrationen */
    public static function run(): array
    {
        DB::$pdo->exec('CREATE TABLE IF NOT EXISTS vt_migrations (name VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = [];
        foreach (self::pending() as $f) {
            $sql = (string)file_get_contents($f);
            // MySQL-DDL ist nicht transaktional: Statements einzeln ausführen, Fortschritt je Datei festhalten.
            foreach (self::split($sql) as $stmt) DB::$pdo->exec($stmt);
            DB::insert('vt_migrations', ['name' => basename($f)]);
            $done[] = basename($f);
        }
        return $done;
    }

    private static function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $out = [];
        foreach (preg_split('/;\s*(\r?\n|$)/', $sql) ?: [] as $s) {
            $s = trim($s);
            if ($s !== '') $out[] = $s;
        }
        return $out;
    }
}
