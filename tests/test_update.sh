#!/usr/bin/env bash
# Updater-Test in einer Kopie der Anwendung mit eigener Datenbank (vt_upd): Erfolg, Rollback bei defekter Migration,
# Schutz vor Zip-Slip, falsche Versionsnummer, Erhalt von Konfiguration/Uploads.
set -euo pipefail
SRC="$(cd "$(dirname "$0")/.." && pwd)"; T=/tmp/vt-upd; R=/tmp/vt-rel
rm -rf "$T" "$R"; mkdir -p "$T" "$R"
(cd "$SRC" && tar --exclude=./build --exclude=./storage --exclude=./.git -cf - .) | tar -xf - -C "$T"
mkdir -p "$T"/storage/{cache,tmp,backups,uploads,logs,sessions}
sed "s/'db_name' => 'vt_dev'/'db_name' => 'vt_upd'/" "$SRC/storage/config.php" > "$T/storage/config.php"
touch "$T/storage/installed.lock"; echo "UPLOAD" > "$T/storage/uploads/marker.txt"
mysqldump -uvt -pvtpass vt_dev 2>/dev/null | mysql -uvt -pvtpass vt_upd
mysql -uvt -pvtpass vt_upd -e "drop table if exists vt_probe, vt_probe2"

mkrel() { # name version migration-sql(optional)
  local d="$R/$1"; mkdir -p "$d"; (cd "$T" && tar --exclude=./storage --exclude=./tests -cf - .) | tar -xf - -C "$d"
  echo "$2" > "$d/VERSION"; [ -n "${3:-}" ] && echo "$3" > "$d/database/migrations/$4"
  (cd "$d" && zip -qr "$R/$1.zip" .)
}
mkrel ok 1.0.1 "CREATE TABLE vt_probe (id INT PRIMARY KEY) ENGINE=InnoDB;" 002_probe.sql
mkrel bad 1.0.2 "CREATE TABLE vt_probe2 (id INT PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO vt_gibt_es_nicht VALUES (1);" 003_bad.sql
mkrel wrongver 9.9.9
echo "9.9.8" > "$R/wrongver/VERSION"; (cd "$R/wrongver" && rm -f "$R/wrongver.zip" && zip -qr "$R/wrongver.zip" .)
# Zip-Slip-Paket
python3 - <<PY
import zipfile
z = zipfile.ZipFile("$R/slip.zip", "w"); z.writestr("VERSION", "1.0.5"); z.writestr("../evil.php", "<?php echo 1;"); z.close()
PY

cat > "$T/upd_cli.php" <<'PHP'
<?php
define('APP_ROOT', __DIR__);
require APP_ROOT . '/app/bootstrap.php';
use VT\Core\{Config, DB}; use VT\Services\Updater;
Config::load(); DB::connect(Config::get('db_host'), Config::get('db_name'), Config::get('db_user'), Config::get('db_pass'), (int)Config::get('db_port', 3306));
$n = 0; function ok($c, $m) { global $n; $n++; if (!$c) { echo "FEHLER: $m\n"; exit(1); } echo "ok   $m\n"; }
function tryit(callable $f): ?string { try { $f(); return null; } catch (Throwable $e) { return $e->getMessage(); } }
$R = '/tmp/vt-rel';
$tables = fn() => DB::col("SHOW TABLES LIKE 'vt\\_%'");
$before = count($tables());
ok(trim(file_get_contents(APP_ROOT . '/VERSION')) === '1.0.0', 'Ausgangsversion 1.0.0');

$e = tryit(fn() => Updater::installPackage("$R/slip.zip", '1.0.5')); ok($e && str_contains($e, 'Unsicheres Paket'), 'Zip-Slip wird abgelehnt');
ok(!file_exists(dirname(APP_ROOT) . '/evil.php') && !file_exists(APP_ROOT . '/../evil.php'), 'nichts ausserhalb entpackt');
$e = tryit(fn() => Updater::installPackage("$R/wrongver.zip", '9.9.9')); ok($e && str_contains($e, 'Versionsnummer'), 'falsche Versionsnummer im Paket wird abgelehnt');
ok(trim(file_get_contents(APP_ROOT . '/VERSION')) === '1.0.0', 'Version nach Ablehnung unverändert');
$e = tryit(fn() => Updater::installPackage("$R/ok.zip", '1.0.0')); ok($e && str_contains($e, 'nicht neuer'), 'gleiche Version wird nicht installiert');
ok(!is_file(APP_ROOT . '/storage/maintenance.flag'), 'Wartungsmodus nach Fehlern beendet');

// Fehlerhafte Migration: muss Code UND Datenbank zurücksetzen
$e = tryit(fn() => Updater::installPackage("$R/bad.zip", '1.0.2')); ok($e && str_contains($e, 'zurückgesetzt'), 'defekte Migration löst Rollback aus');
ok(trim(file_get_contents(APP_ROOT . '/VERSION')) === '1.0.0', 'Code zurückgesetzt (VERSION 1.0.0)');
ok(!file_exists(APP_ROOT . '/database/migrations/003_bad.sql'), 'defekte Migrationsdatei entfernt');
ok(!in_array('vt_probe2', $tables()), 'teilweise angelegte Tabelle durch DB-Rollback entfernt');
ok(count($tables()) === $before, 'Anzahl Tabellen wie vorher');
ok(!is_file(APP_ROOT . '/storage/maintenance.flag'), 'Wartungsmodus beendet');
ok(is_file(APP_ROOT . '/storage/uploads/marker.txt'), 'Uploads unangetastet');
ok(DB::val('SELECT COUNT(*) FROM vt_users') >= 1, 'Daten vorhanden');

// Erfolgreiches Update
$users = (int)DB::val('SELECT COUNT(*) FROM vt_users');
$cfgBefore = md5_file(APP_ROOT . '/storage/config.php');
$r = Updater::installPackage("$R/ok.zip", '1.0.1');
ok($r['from'] === '1.0.0' && $r['to'] === '1.0.1', 'Update 1.0.0 -> 1.0.1');
ok(trim(file_get_contents(APP_ROOT . '/VERSION')) === '1.0.1', 'VERSION aktualisiert');
ok(in_array('002_probe.sql', $r['migrations']) && in_array('vt_probe', $tables()), 'Migration angewendet');
ok(md5_file(APP_ROOT . '/storage/config.php') === $cfgBefore, 'Konfiguration unverändert');
ok(is_file(APP_ROOT . '/storage/uploads/marker.txt'), 'Uploads erhalten');
ok((int)DB::val('SELECT COUNT(*) FROM vt_users') === $users, 'Benutzerdaten erhalten');
ok(is_file(APP_ROOT . '/storage/backups/' . $r['backup']) && is_file(APP_ROOT . '/storage/backups/' . $r['db_dump']), 'Code- und DB-Sicherung angelegt');
ok(!is_file(APP_ROOT . '/storage/maintenance.flag'), 'Wartungsmodus beendet');

// Update-Kanäle: Auswahl des neuesten Releases ohne Netzwerk
$rel = fn($tag, $pre = false, $draft = false) => ['tag_name' => $tag, 'prerelease' => $pre, 'draft' => $draft];
$list = [$rel('v1.0.12'), $rel('v1.1.0-beta.2', true), $rel('v1.1.0-beta.10', true), $rel('v1.1.0', false, true), $rel('v1.0.9'), $rel('nightly', true), $rel('v1.2.0-rc.1', true)];
ok(Updater::pick($list, 'stable')['tag_name'] === 'v1.0.12', 'Stable wählt die neueste reguläre Version, keine Beta, keinen Entwurf');
ok(Updater::pick($list, 'beta')['tag_name'] === 'v1.1.0-beta.10', 'Beta wählt die neueste Vorabversion (beta.10 vor beta.2), ignoriert Entwurf und fremde Tags');
$list[] = $rel('v1.1.0');
ok(Updater::pick($list, 'beta')['tag_name'] === 'v1.1.0', 'Eine Stable-Version ist neuer als ihre Betas');
ok(Updater::pick($list, 'stable')['tag_name'] === 'v1.1.0', 'Stable wählt nach der Veröffentlichung die neue Version');
ok(Updater::pick([], 'beta') === null && Updater::pick([$rel('v2.0.0-beta.1', true)], 'stable') === null, 'Ohne passendes Release: null');
ok(version_compare('1.1.0-beta.1', '1.0.11', '>') && version_compare('1.1.0', '1.1.0-beta.3', '>'), 'Versionsvergleich Beta/Stable');
DB::q("DELETE FROM vt_settings WHERE `key`='update_channel'"); Config::set('update_channel', null);
ok(Updater::channel() === 'stable', 'Standardkanal ist stable');
file_put_contents(APP_ROOT . '/storage/cache/update-check-stable.json', '{}');
Updater::setChannel('beta');
ok(Updater::channel() === 'beta' && !is_file(APP_ROOT . '/storage/cache/update-check-stable.json'), 'Kanal beta gespeichert, Zwischenspeicher geleert');
ok(tryit(fn() => Updater::setChannel('canary')) !== null && Updater::channel() === 'beta', 'Unbekannter Kanal wird abgelehnt');
Config::set('update_channel', 'unfug'); ok(Updater::channel() === 'stable', 'Ungültiger gespeicherter Kanal fällt auf stable zurück');
Updater::setChannel('stable');

// Manuelles Zurücksetzen auf die letzte Sicherung
$file = Updater::rollbackLatest(); ok(str_starts_with($file, 'code-1.0.0-'), 'Rollback auf Sicherung 1.0.0: ' . $file);
ok(trim(file_get_contents(APP_ROOT . '/VERSION')) === '1.0.0', 'Rollback stellt Code wieder her');
echo "\nALLE $n CHECKS BESTANDEN\n";
PHP
cd "$T" && php upd_cli.php
