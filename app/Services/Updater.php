<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{Config, DB, Migrator, Security};

/**
 * In-App-Updater: prüft GitHub-Releases, sichert Code + Datenbank, spielt das Release ein,
 * migriert die Datenbank und stellt bei Fehlern den vorherigen Stand wieder her.
 * Nie angetastet werden: storage/ (Konfiguration, Uploads, Backups, Logs).
 */
final class Updater
{
    public const REPO = 'lfausch/vylaris-tasks';
    /** Trennmarke zwischen SQL-Anweisungen in Datenbank-Sicherungen. */
    private const SEP = "\n/*vt-stmt*/\n";
    private const ALLOWED_HOSTS = ['github.com', 'api.github.com', 'objects.githubusercontent.com', 'codeload.github.com', 'release-assets.githubusercontent.com'];
    /** Verzeichnisse, die vollständig ersetzt werden (enthalten nur Programmcode). */
    private const REPLACE_DIRS = ['app', 'assets', 'database', 'docs'];
    private const REPLACE_FILES = ['index.php', 'VERSION', '.htaccess', 'README.md', 'LICENSE', 'CHANGELOG.md'];

    /** Update-Kanäle: stable = nur reguläre Releases, beta = zusätzlich Vorabversionen (vX.Y.Z-beta.N). */
    public const CHANNELS = ['stable', 'beta'];

    public static function channel(): string
    {
        $c = (string)Config::setting('update_channel', 'stable');
        return in_array($c, self::CHANNELS, true) ? $c : 'stable';
    }

    public static function setChannel(string $channel): void
    {
        if (!in_array($channel, self::CHANNELS, true)) throw new \InvalidArgumentException('Unbekannter Kanal');
        Config::set('update_channel', $channel);
        foreach (glob(APP_ROOT . '/storage/cache/update-check*.json') ?: [] as $f) @unlink($f);
    }

    /**
     * Wählt aus einer Release-Liste der GitHub-API das neueste Release des Kanals.
     * Entwürfe werden nie genommen. Stable: nur vX.Y.Z ohne Vorabzusatz. Beta: zusätzlich vX.Y.Z-beta.N
     * (eine Stable-Version ist neuer als ihre eigenen Betas).
     */
    public static function pick(array $releases, string $channel): ?array
    {
        $re = $channel === 'beta' ? '/^v?\d+\.\d+\.\d+(-beta\.\d+)?$/' : '/^v?\d+\.\d+\.\d+$/';
        $best = null;
        foreach ($releases as $r) {
            if (!is_array($r) || !empty($r['draft']) || empty($r['tag_name'])) continue;
            $tag = (string)$r['tag_name'];
            if (!preg_match($re, $tag)) continue;
            if ($channel !== 'beta' && !empty($r['prerelease'])) continue;
            if ($best === null || version_compare(self::normalize($tag), self::normalize((string)$best['tag_name']), '>')) $best = $r;
        }
        return $best;
    }

    public static function repo(): string
    {
        $r = (string)Config::get('update_repo', self::REPO);
        return preg_match('#^[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+$#', $r) ? $r : self::REPO;
    }

    private static function http(string $url, ?string $saveTo = null, int $maxBytes = 80 * 1048576): string|bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!str_starts_with($url, 'https://') || !in_array($host, self::ALLOWED_HOSTS, true)) throw new \RuntimeException('Download-Adresse nicht erlaubt');
        $ch = curl_init($url);
        $fh = $saveTo ? fopen($saveTo, 'wb') : null;
        $opts = [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 240, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'VylarisTasks-Updater/' . Config::version(), CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NOPROGRESS => false, CURLOPT_PROGRESSFUNCTION => fn($r, $total, $dl) => $dl > $maxBytes ? 1 : 0,
        ];
        if ($fh) $opts[CURLOPT_FILE] = $fh; else $opts[CURLOPT_RETURNTRANSFER] = true;
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        $finalHost = parse_url((string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST);
        curl_close($ch);
        if ($fh) fclose($fh);
        if ($res === false || $code >= 400) throw new \RuntimeException('Download fehlgeschlagen' . ($err ? ": $err" : " (HTTP $code)"));
        if (!str_ends_with((string)$finalHost, 'github.com') && !str_ends_with((string)$finalHost, 'githubusercontent.com')) throw new \RuntimeException('Unerwartete Weiterleitung');
        return $res;
    }

    public static function normalize(string $v): string
    {
        return ltrim(trim($v), 'vV');
    }

    public static function check(bool $force = false): array
    {
        $channel = self::channel();
        $cacheFile = APP_ROOT . "/storage/cache/update-check-$channel.json";
        $current = Config::version();
        if (!$force && is_file($cacheFile) && filemtime($cacheFile) > time() - 3600) {
            $c = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($c)) return ['current' => $current, 'channel' => $channel, 'available' => version_compare($c['latest'], $current, '>')] + $c;
        }
        $info = ['latest' => $current, 'notes' => '', 'published_at' => null, 'url' => null, 'asset_url' => null, 'sha_url' => null, 'name' => null, 'prerelease' => false];
        try {
            $api = 'https://api.github.com/repos/' . self::repo();
            if ($channel === 'beta') {
                $list = json_decode((string)self::http("$api/releases?per_page=30"), true);
                $j = is_array($list) ? self::pick($list, 'beta') : null;
            } else {
                $j = json_decode((string)self::http("$api/releases/latest"), true);
            }
            if (is_array($j) && !empty($j['tag_name'])) {
                $info['latest'] = self::normalize((string)$j['tag_name']);
                $info['notes'] = mb_substr((string)($j['body'] ?? ''), 0, 6000);
                $info['published_at'] = $j['published_at'] ?? null;
                $info['url'] = $j['html_url'] ?? null;
                $info['name'] = $j['name'] ?? $j['tag_name'];
                $info['prerelease'] = !empty($j['prerelease']);
                foreach ((array)($j['assets'] ?? []) as $a) {
                    if (preg_match('/^vylaris-tasks-[0-9.]+(-beta\.[0-9]+)?\.zip$/', (string)$a['name'])) $info['asset_url'] = $a['browser_download_url'];
                    if (preg_match('/^vylaris-tasks-[0-9.]+(-beta\.[0-9]+)?\.zip\.sha256$/', (string)$a['name'])) $info['sha_url'] = $a['browser_download_url'];
                }
                if (!$info['asset_url'] && !empty($j['zipball_url'])) $info['asset_url'] = $j['zipball_url'];
            }
            @file_put_contents($cacheFile, json_encode($info));
        } catch (\Throwable $e) {
            return ['current' => $current, 'channel' => $channel, 'available' => false, 'error' => $e->getMessage()] + $info;
        }
        return ['current' => $current, 'channel' => $channel, 'available' => version_compare($info['latest'], $current, '>')] + $info;
    }

    /** Veröffentlichte Versionen eines Kanals für die Anzeige (ohne Entwürfe; «stable» ohne Vorabversionen), neueste zuerst. */
    public static function historyFrom(array $list, string $channel, int $limit = 15): array
    {
        $out = [];
        foreach ($list as $j) {
            if (!is_array($j) || empty($j['tag_name']) || !empty($j['draft'])) continue;
            if ($channel !== 'beta' && !empty($j['prerelease'])) continue;
            $out[] = [
                'version' => self::normalize((string)$j['tag_name']), 'name' => (string)($j['name'] ?? $j['tag_name']), 'published_at' => $j['published_at'] ?? null,
                'prerelease' => !empty($j['prerelease']), 'url' => is_string($j['html_url'] ?? null) && str_starts_with($j['html_url'], 'https://') ? $j['html_url'] : null,
                'notes' => mb_substr((string)($j['body'] ?? ''), 0, 4000),
            ];
        }
        usort($out, fn($a, $b) => version_compare($b['version'], $a['version']));
        return array_slice($out, 0, $limit);
    }

    /** Änderungsprotokoll dieser Installation (CHANGELOG.md), falls GitHub nicht erreichbar ist. */
    public static function parseChangelog(string $md, int $limit = 15): array
    {
        $out = [];
        $parts = preg_split('/^## \[([^\]]+)\](?:\s*-\s*(\S+))?[^\n]*\n/m', $md, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        for ($i = 1; $i + 2 < count($parts); $i += 3) {
            $v = self::normalize((string)$parts[$i]);
            if (!preg_match('/^\d+\.\d+\.\d+(-beta\.\d+)?$/', $v)) continue;
            $out[] = ['version' => $v, 'name' => $v, 'published_at' => $parts[$i + 1] ?: null, 'prerelease' => str_contains($v, '-'), 'url' => null, 'notes' => mb_substr(trim((string)($parts[$i + 2] ?? '')), 0, 4000)];
        }
        return array_slice($out, 0, $limit);
    }

    /** Markiert jede Version als installiert oder neuer als die installierte. */
    public static function markHistory(array $releases, string $current): array
    {
        return array_map(function ($r) use ($current) {
            $c = version_compare($r['version'], $current);
            return $r + ['installed' => $c === 0, 'newer' => $c > 0];
        }, $releases);
    }

    public static function history(bool $force = false): array
    {
        $channel = self::channel(); $current = Config::version();
        $cacheFile = APP_ROOT . "/storage/cache/update-history-$channel.json";
        $rel = null; $source = 'github';
        if (!$force && is_file($cacheFile) && filemtime($cacheFile) > time() - 3600) {
            $c = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($c) && is_array($c['releases'] ?? null)) $rel = $c['releases'];
        }
        if ($rel === null) {
            try {
                $list = json_decode((string)self::http('https://api.github.com/repos/' . self::repo() . '/releases?per_page=30'), true);
                if (!is_array($list)) throw new \RuntimeException('keine Antwort');
                $rel = self::historyFrom($list, $channel);
                if ($rel) @file_put_contents($cacheFile, json_encode(['releases' => $rel]));
            } catch (\Throwable $e) { $rel = []; }
            if (!$rel) {
                $f = APP_ROOT . '/CHANGELOG.md';
                $rel = is_file($f) ? self::parseChangelog((string)file_get_contents($f)) : [];
                $source = 'local';
            }
        }
        return ['channel' => $channel, 'current' => $current, 'source' => $source, 'releases' => self::markHistory($rel, $current)];
    }

    public static function backups(): array
    {
        $out = [];
        foreach (glob(APP_ROOT . '/storage/backups/code-*.zip') ?: [] as $f) $out[] = ['file' => basename($f), 'size' => filesize($f), 'created_at' => date('Y-m-d H:i:s', filemtime($f))];
        usort($out, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $out;
    }

    /** Lädt das neueste Release von GitHub, prüft die Prüfsumme und installiert es. */
    public static function run(): array
    {
        @set_time_limit(600);
        ignore_user_abort(true);
        $info = self::check(true);
        if (!empty($info['error'])) throw new \RuntimeException($info['error']);
        if (!$info['available'] || !$info['asset_url']) throw new \RuntimeException('Kein Update verfügbar');
        $dl = APP_ROOT . '/storage/tmp/download-' . bin2hex(random_bytes(4));
        mkdir($dl, 0755, true);
        try {
            $zipPath = "$dl/release.zip";
            self::http($info['asset_url'], $zipPath);
            // Prüfsumme (falls das Release eine .sha256-Datei enthält)
            if ($info['sha_url']) {
                $expected = strtolower(substr(trim((string)self::http($info['sha_url'])), 0, 64));
                if (!hash_equals($expected, hash_file('sha256', $zipPath))) throw new \RuntimeException('Prüfsumme des Pakets stimmt nicht überein');
            }
            return self::installPackage($zipPath, (string)$info['latest']);
        } finally {
            self::rrmdir($dl);
        }
    }

    /**
     * Installiert ein Release-Paket (ZIP): prüft es, sichert Code und Datenbank, tauscht den Programmcode aus,
     * migriert die Datenbank und stellt bei jedem Fehler Code und Datenbank wieder her.
     * Konfiguration, Uploads und Branding (storage/) bleiben unberührt.
     */
    public static function installPackage(string $zipPath, string $latest): array
    {
        @set_time_limit(600);
        ignore_user_abort(true);
        if (!version_compare($latest, Config::version(), '>')) throw new \RuntimeException('Die Version des Pakets ist nicht neuer als die installierte');
        $lock = fopen(APP_ROOT . '/storage/cache/update.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new \RuntimeException('Ein Update läuft bereits');
        $work = APP_ROOT . '/storage/tmp/update-' . bin2hex(random_bytes(4));
        $flag = APP_ROOT . '/storage/maintenance.flag';
        $old = Config::version();
        $backupFile = null;
        $dbDump = null;
        $swapped = false;
        $migrating = false;
        try {
            mkdir($work, 0755, true);
            $zip = new \ZipArchive();
            if ($zip->open($zipPath) !== true) throw new \RuntimeException('Paket konnte nicht geöffnet werden');
            // Zip-Slip-Schutz
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string)$zip->getNameIndex($i);
                if (str_contains($n, '..') || str_starts_with($n, '/') || str_contains($n, '\\')) throw new \RuntimeException('Unsicheres Paket');
            }
            $zip->extractTo("$work/new");
            $zip->close();
            $root = self::findRoot("$work/new");
            self::validate($root, $latest);

            touch($flag);
            $backupFile = self::backupCode();
            $dbDump = self::dumpDatabase();

            // Austausch der Programmverzeichnisse
            $swapDir = "$work/old";
            mkdir($swapDir, 0755, true);
            foreach (self::REPLACE_DIRS as $d) {
                if (is_dir("$root/$d")) {
                    if (is_dir(APP_ROOT . "/$d")) rename(APP_ROOT . "/$d", "$swapDir/$d");
                    rename("$root/$d", APP_ROOT . "/$d");
                }
            }
            foreach (self::REPLACE_FILES as $f) if (is_file("$root/$f")) copy("$root/$f", APP_ROOT . "/$f");
            $swapped = true;

            @array_map('unlink', glob(APP_ROOT . '/storage/cache/migrated-*') ?: []);
            $migrating = true;
            $applied = Migrator::run();
            @unlink(APP_ROOT . '/storage/cache/update-check.json');
            if (function_exists('opcache_reset')) @opcache_reset();
            Security::audit('update.success', null, ['from' => $old, 'to' => $latest, 'migrations' => $applied]);
            return ['from' => $old, 'to' => $latest, 'migrations' => $applied, 'backup' => basename((string)$backupFile), 'db_dump' => basename((string)$dbDump)];
        } catch (\Throwable $e) {
            if ($swapped || $backupFile) {
                try { self::restore((string)$backupFile); } catch (\Throwable $e2) { error_log('Rollback (Code) fehlgeschlagen: ' . $e2->getMessage()); }
            }
            if ($migrating && $dbDump) {
                try { self::restoreDatabase($dbDump); } catch (\Throwable $e2) { error_log('Rollback (Datenbank) fehlgeschlagen: ' . $e2->getMessage()); }
            }
            try { Security::audit('update.failed', null, ['error' => $e->getMessage(), 'to' => $latest]); } catch (\Throwable) {}
            throw new \RuntimeException('Update fehlgeschlagen und zurückgesetzt: ' . $e->getMessage());
        } finally {
            @unlink($flag);
            self::rrmdir($work);
            if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
        }
    }

    private static function findRoot(string $dir): string
    {
        if (is_file("$dir/VERSION")) return $dir;
        foreach (glob("$dir/*", GLOB_ONLYDIR) ?: [] as $d) if (is_file("$d/VERSION")) return $d;
        throw new \RuntimeException('Paketstruktur ungültig (VERSION fehlt)');
    }

    private static function validate(string $root, string $expectedVersion): void
    {
        foreach (['index.php', 'app/bootstrap.php', 'app/routes.php', 'database/migrations'] as $must) {
            if (!file_exists("$root/$must")) throw new \RuntimeException("Paket unvollständig: $must fehlt");
        }
        if (self::normalize((string)file_get_contents("$root/VERSION")) !== $expectedVersion) throw new \RuntimeException('Versionsnummer im Paket stimmt nicht mit dem Release überein');
        foreach (['index.php', 'app/bootstrap.php', 'app/routes.php'] as $php) {
            if (!str_starts_with((string)file_get_contents("$root/$php"), '<?php')) throw new \RuntimeException("Ungültige Datei: $php");
        }
    }

    public static function backupCode(): string
    {
        $dir = APP_ROOT . '/storage/backups';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $file = "$dir/code-" . Config::version() . '-' . date('Ymd-His') . '.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach (self::REPLACE_DIRS as $d) self::addDir($zip, APP_ROOT . "/$d", $d);
        foreach (self::REPLACE_FILES as $f) if (is_file(APP_ROOT . "/$f")) $zip->addFile(APP_ROOT . "/$f", $f);
        $zip->close();
        // nur die letzten 5 Code-Backups behalten
        $all = glob("$dir/code-*.zip") ?: [];
        usort($all, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($all, 5) as $old) @unlink($old);
        return $file;
    }

    private static function addDir(\ZipArchive $zip, string $path, string $local): void
    {
        if (!is_dir($path)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $zip->addFile($f->getPathname(), $local . '/' . substr($f->getPathname(), strlen($path) + 1));
    }

    /** SQL-Sicherung aller VylarisTasks-Tabellen (gzip). */
    public static function dumpDatabase(): string
    {
        $dir = APP_ROOT . '/storage/backups';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $file = "$dir/db-" . Config::version() . '-' . date('Ymd-His') . '.sql.gz';
        $gz = gzopen($file, 'wb6');
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;" . self::SEP);
        foreach (DB::col("SHOW TABLES LIKE 'vt\\_%'") as $t) {
            $create = DB::one("SHOW CREATE TABLE `$t`");
            gzwrite($gz, "DROP TABLE IF EXISTS `$t`;" . self::SEP . array_values($create)[1] . ";" . self::SEP);
            $st = DB::$pdo->query("SELECT * FROM `$t`", \PDO::FETCH_ASSOC);
            $batch = [];
            while ($row = $st->fetch()) {
                $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : DB::$pdo->quote((string)$v), $row)) . ')';
                if (count($batch) >= 200) { gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(',', $batch) . ";" . self::SEP); $batch = []; }
            }
            if ($batch) gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(',', $batch) . ";" . self::SEP);
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;" . self::SEP);
        gzclose($gz);
        @chmod($file, 0640);
        $all = glob("$dir/db-*.sql.gz") ?: [];
        usort($all, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($all, 5) as $old) @unlink($old);
        return $file;
    }

    /** Spielt eine mit dumpDatabase() erzeugte Sicherung ein (ersetzt alle vt_-Tabellen). */
    public static function restoreDatabase(string $file): void
    {
        if (!is_file($file)) throw new \RuntimeException('Datenbank-Sicherung nicht gefunden');
        $gz = gzopen($file, 'rb');
        if (!$gz) throw new \RuntimeException('Datenbank-Sicherung nicht lesbar');
        $buf = '';
        $run = function (string $sql): void { if (trim($sql) !== '') DB::$pdo->exec($sql); };
        // Tabellen, die erst durch das fehlgeschlagene Update entstanden sind, müssen ebenfalls verschwinden.
        DB::$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::col("SHOW TABLES LIKE 'vt\\_%'") as $t) DB::$pdo->exec("DROP TABLE IF EXISTS `$t`");
        while (!gzeof($gz)) {
            $buf .= (string)gzread($gz, 262144);
            while (($pos = strpos($buf, self::SEP)) !== false) {
                $run(substr($buf, 0, $pos));
                $buf = substr($buf, $pos + strlen(self::SEP));
            }
        }
        gzclose($gz);
        $run($buf);
        DB::$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    /** Stellt Programmcode aus einem Code-Backup wieder her (Daten und Konfiguration bleiben unberührt). */
    public static function restore(string $backupFile): void
    {
        if (!is_file($backupFile)) throw new \RuntimeException('Backup nicht gefunden');
        $tmp = APP_ROOT . '/storage/tmp/restore-' . bin2hex(random_bytes(4));
        $zip = new \ZipArchive();
        if ($zip->open($backupFile) !== true) throw new \RuntimeException('Backup nicht lesbar');
        for ($i = 0; $i < $zip->numFiles; $i++) if (str_contains((string)$zip->getNameIndex($i), '..')) throw new \RuntimeException('Unsicheres Backup');
        $zip->extractTo($tmp);
        $zip->close();
        foreach (self::REPLACE_DIRS as $d) {
            if (is_dir("$tmp/$d")) {
                self::rrmdir(APP_ROOT . "/$d");
                rename("$tmp/$d", APP_ROOT . "/$d");
            }
        }
        foreach (self::REPLACE_FILES as $f) if (is_file("$tmp/$f")) copy("$tmp/$f", APP_ROOT . "/$f");
        @array_map('unlink', glob(APP_ROOT . '/storage/cache/migrated-*') ?: []);
        if (function_exists('opcache_reset')) @opcache_reset();
        self::rrmdir($tmp);
    }

    public static function rollbackLatest(): string
    {
        $b = self::backups();
        if (!$b) throw new \RuntimeException('Kein Backup vorhanden');
        self::restore(APP_ROOT . '/storage/backups/' . $b[0]['file']);
        Security::audit('update.rollback', null, ['file' => $b[0]['file']]);
        return $b[0]['file'];
    }

    public static function rrmdir(string $d): void
    {
        if (!is_dir($d)) return;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($d);
    }
}
