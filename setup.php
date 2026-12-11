<?php
declare(strict_types=1);

/**
 * Setup-Assistent. Läuft nur, solange keine Installation existiert.
 * Nach Abschluss wird der Installer gesperrt (storage/installed.lock + Konfiguration) und – wenn möglich – gelöscht.
 */
require __DIR__ . '/app/bootstrap.php';

use VT\Controllers\{ChatController, WorkspaceController};
use VT\Core\{Auth, Branding, Config, Crypto, DB, Mailer, Migrator, Security};

const SETUP_STEPS = ['welcome', 'requirements', 'php', 'database', 'install', 'smtp', 'general', 'branding', 'account', 'finish'];

foreach (['storage', 'storage/logs', 'storage/cache', 'storage/uploads', 'storage/sessions', 'storage/backups', 'storage/tmp'] as $d) {
    if (!is_dir(APP_ROOT . "/$d")) @mkdir(APP_ROOT . "/$d", 0755, true);
}

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

Auth::startSession();
// Gesperrt, sobald die Installation abgeschlossen ist. Einzige Ausnahme: die Abschlussseite für genau die
// Sitzung, die die Installation soeben beendet hat (sie zeigt einmalig die Cron-URL an).
$justFinished = ($_GET['step'] ?? '') === 'finish' && !empty($_SESSION['setup']['done']) && $_SERVER['REQUEST_METHOD'] === 'GET';
$locked = (is_file(APP_ROOT . '/storage/installed.lock') || Config::load()) && !$justFinished;
if ($locked) {
    page_start(t('setup.title'), null);
    echo '<div class="card card-pad text-center"><i class="bx bx-lock-alt text-4xl text-mute"></i><p class="mt-3 font-medium">' . e(t('setup.locked')) . '</p><p class="hint">' . e(t('setup.locked.hint')) . '</p>'
        . '<a class="btn btn-primary mt-4" href="' . e(url('')) . '">' . e(t('setup.open_app')) . '</a></div>';
    page_end();
    exit;
}

$S = &$_SESSION['setup'];
$S = $S ?? ['db' => null, 'app_key' => Crypto::generateKey(), 'smtp' => [], 'general' => [], 'brand' => [], 'files' => []];
$step = $_GET['step'] ?? 'welcome';
if (!in_array($step, SETUP_STEPS, true)) $step = 'welcome';
$error = null;
$notice = null;

// Zugriff auf spätere Schritte nur, wenn die früheren erledigt sind
$needs = ['install' => 'db', 'smtp' => 'installed', 'general' => 'installed', 'branding' => 'installed', 'account' => 'installed', 'finish' => 'done'];
if (isset($needs[$step]) && empty($S[$needs[$step]] ?? ($needs[$step] === 'db' ? $S['db'] : null))) {
    if ($needs[$step] === 'db' && !$S['db']) redirect('database');
    if ($needs[$step] === 'installed' && empty($S['installed'])) redirect($S['db'] ? 'install' : 'database');
    if ($needs[$step] === 'done' && empty($S['done'])) redirect('welcome');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tok = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals(Auth::csrf(), $tok)) {
        $error = t('setup.error.csrf');
    } else {
        try {
            $r = handle_post($step, $S);
            if ($r['error'] ?? null) $error = $r['error'];
            elseif ($r['notice'] ?? null) $notice = $r['notice'];
            if (!$error && !empty($r['next'])) redirect($r['next']);
        } catch (Throwable $e) {
            error_log('Setup: ' . $e->getMessage());
            $error = t('setup.error.generic', ['error' => $e->getMessage()]);
        }
    }
}

render_step($step, $S, $error, $notice);

// ======================================================================================================

function redirect(string $step): never
{
    header('Location: ' . url('setup.php') . '?step=' . $step);
    exit;
}

function post(string $k, string $d = ''): string
{
    return trim((string)($_POST[$k] ?? $d));
}

function db_connect(array $c): void
{
    DB::connect($c['host'], $c['name'], $c['user'], $c['pass'], (int)$c['port']);
}

function handle_post(string $step, array &$S): array
{
    switch ($step) {
        case 'database':
            $c = ['host' => post('host', 'localhost'), 'port' => (int)post('port', '3306') ?: 3306, 'name' => post('name'), 'user' => post('user'), 'pass' => (string)($_POST['pass'] ?? '')];
            if ($c['host'] === '' || $c['name'] === '' || $c['user'] === '') return ['error' => t('setup.error.required')];
            try {
                db_connect($c);
            } catch (Throwable $e) {
                return ['error' => t('setup.db.failed', ['error' => $e->getMessage()])];
            }
            $v = (string)DB::val('SELECT VERSION()');
            $maria = stripos($v, 'mariadb') !== false;
            preg_match('/^(\d+)\.(\d+)/', $v, $m);
            if ($maria ? version_compare($v, '10.3', '<') : version_compare($v, '5.7', '<')) return ['error' => t('setup.db.old_version')];
            $S['db'] = $c;
            $S['db_version'] = $v;
            $existing = (int)DB::val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE 'vt\\_%'");
            $S['existing_tables'] = $existing;
            if ($existing && post('overwrite') !== '1') {
                $S['db'] = null;
                return ['error' => t('setup.db.existing')];
            }
            if ($existing) $S['overwrite'] = true;
            return ['next' => 'install'];

        case 'install':
            db_connect($S['db']);
            if (!empty($S['overwrite'])) {
                DB::$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                foreach (DB::col("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE 'vt\\_%'") as $t) DB::$pdo->exec("DROP TABLE IF EXISTS `$t`");
                DB::$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                $S['overwrite'] = false;
            }
            $applied = Migrator::run();
            $S['installed'] = true;
            $S['migrations'] = count($applied);
            return ['next' => 'smtp'];

        case 'smtp':
            Config::inject(['app_key' => $S['app_key']]);
            $in = ['host' => post('host'), 'port' => (int)post('port', '587'), 'enc' => in_array(post('enc'), ['ssl', 'tls', 'none'], true) ? post('enc') : 'tls', 'user' => post('user'), 'from' => post('from'), 'from_name' => post('from_name')];
            $pass = (string)($_POST['pass'] ?? '');
            if ($pass === '' && !empty($S['smtp']['pass_plain'])) $pass = $S['smtp']['pass_plain'];
            if ($in['host'] !== '' && !filter_var($in['from'], FILTER_VALIDATE_EMAIL)) return ['error' => t('err.email_invalid')];
            $S['smtp'] = $in + ['pass_plain' => $pass];
            if (post('action') === 'test') {
                try {
                    $to = post('test_to');
                    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return ['error' => t('err.email_invalid')];
                    $cfg = ['host' => $in['host'], 'port' => $in['port'], 'enc' => $in['enc'], 'user' => $in['user'], 'pass' => $pass, 'from' => $in['from'], 'from_name' => $in['from_name'] ?: 'Setup'];
                    Mailer::send($to, t('mail.test_subject', ['app' => $in['from_name'] ?: 'Setup']), '<p>' . e(t('mail.test_text', ['name' => ''])) . '</p>', t('mail.test_text', ['name' => '']), $cfg);
                    return ['notice' => t('setup.smtp.test_ok')];
                } catch (Throwable $e) {
                    return ['error' => t('setup.smtp.test_fail', ['error' => $e->getMessage()])];
                }
            }
            return ['next' => 'general'];

        case 'general':
            $S['general'] = ['base_url' => rtrim(post('base_url'), '/'), 'timezone' => in_array(post('timezone'), timezone_identifiers_list(), true) ? post('timezone') : 'Europe/Zurich', 'lazy_cron' => post('lazy_cron') === '1' ? '1' : '0'];
            if (!preg_match('#^https?://#i', $S['general']['base_url'])) return ['error' => t('err.invalid')];
            return ['next' => 'branding'];

        case 'branding':
            $b = ['brand_name' => post('brand_name') ?: Branding::DEFAULTS['brand_name'], 'brand_primary' => valid_color(post('brand_primary'), Branding::DEFAULTS['brand_primary']),
                'brand_secondary' => valid_color(post('brand_secondary'), Branding::DEFAULTS['brand_secondary']), 'brand_accent' => valid_color(post('brand_accent'), Branding::DEFAULTS['brand_accent']),
                'brand_theme' => in_array(post('brand_theme'), ['light', 'dark', 'system'], true) ? post('brand_theme') : 'system', 'brand_footer' => mb_substr(post('brand_footer'), 0, 300), 'brand_mail_sender' => mb_substr(post('brand_mail_sender'), 0, 120)];
            $S['brand'] = $b;
            foreach (['logo' => 'brand_logo', 'login_logo' => 'brand_login_logo', 'favicon' => 'brand_favicon'] as $f => $key) {
                if (!empty($_FILES[$f]['name'])) {
                    $up = Security::storeUpload($_FILES[$f], 2 * 1048576, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico']);
                    $dir = APP_ROOT . '/storage/uploads/brand';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $name = bin2hex(random_bytes(8)) . '.' . strtolower(pathinfo($up['filename'], PATHINFO_EXTENSION));
                    rename(APP_ROOT . '/storage/uploads/' . $up['stored_name'], "$dir/$name");
                    $S['files'][$key] = $name;
                }
            }
            return ['next' => 'account'];

        case 'account':
            $name = post('name');
            $email = mb_strtolower(post('email'));
            if (mb_strlen($name) < 2) return ['error' => t('err.name_required')];
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => t('err.email_invalid')];
            finalize($S, $name, $email, post('workspace') ?: 'Allgemein');
            return ['next' => 'finish'];
    }
    return [];
}

function finalize(array &$S, string $name, string $email, string $workspace): void
{
    $cfg = [
        'installed' => true, 'installed_at' => date('c'), 'db_host' => $S['db']['host'], 'db_port' => $S['db']['port'], 'db_name' => $S['db']['name'],
        'db_user' => $S['db']['user'], 'db_pass' => $S['db']['pass'], 'app_key' => $S['app_key'], 'base_url' => $S['general']['base_url'],
        'timezone' => $S['general']['timezone'], 'update_repo' => 'lfausch/vylaris-tasks',
    ];
    Config::inject($cfg);
    date_default_timezone_set($cfg['timezone']);
    db_connect($S['db']);
    DB::tx(function () use ($S, $name, $email, $workspace) {
        $secret = random_token(32);
        $kv = $S['brand'] + $S['files'] + ['cron_secret' => $secret, 'lazy_cron' => $S['general']['lazy_cron'], 'brand_mail_sender' => $S['brand']['brand_mail_sender'] ?? ''];
        $smtp = $S['smtp'];
        if (!empty($smtp['host'])) {
            $kv += ['smtp_host' => $smtp['host'], 'smtp_port' => (string)$smtp['port'], 'smtp_enc' => $smtp['enc'], 'smtp_user' => $smtp['user'], 'smtp_from' => $smtp['from'], 'smtp_from_name' => $smtp['from_name'] ?: ($S['brand']['brand_name'] ?? '')];
            if (($smtp['pass_plain'] ?? '') !== '') $kv['smtp_pass'] = Crypto::encrypt($smtp['pass_plain']);
        }
        foreach ($kv as $k => $v) DB::q('INSERT INTO vt_settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$k, (string)$v]);
        $uid = DB::insert('vt_users', ['email' => $email, 'name' => mb_substr($name, 0, 120), 'is_admin' => 1, 'color' => $S['brand']['brand_primary'] ?? '#6366f1']);
        ChatController::globalChannelId();
        WorkspaceController::createWorkspace($uid, mb_substr($workspace, 0, 120));
        Security::audit('install.complete', $email, ['version' => Config::version()], $uid);
        $_SESSION['setup']['uid'] = $uid;
        $_SESSION['setup']['cron_secret'] = $secret;
    });
    // Konfiguration atomar schreiben und Installer sperren
    $file = APP_ROOT . '/storage/config.php';
    $tmp = $file . '.tmp';
    file_put_contents($tmp, "<?php\n// Von setup.php erzeugt – enthält Zugangsdaten, nicht weitergeben.\nreturn " . var_export($cfg, true) . ";\n", LOCK_EX);
    @chmod($tmp, 0640);
    rename($tmp, $file);
    file_put_contents(APP_ROOT . '/storage/installed.lock', date('c') . "\n");
    Auth::login((int)$_SESSION['setup']['uid']);
    $S = &$_SESSION['setup'];
    $S['done'] = true;
}

// ---------------------------------------------------------------------------------------------- Darstellung

function page_start(string $title, ?string $step): void
{
    $steps = array_slice(SETUP_STEPS, 0, -1);
    ?><!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"><link rel="stylesheet" href="<?= e(asset('vendor/boxicons/css/boxicons.min.css')) ?>">
</head><body class="min-h-screen">
<div class="mx-auto w-full max-w-[640px] px-4 py-10">
  <div class="mb-6 flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-xl text-white"><i class="bx bx-cog"></i></span>
    <div><div class="text-lg font-semibold"><?= e(t('setup.title')) ?></div><?php if ($step !== null && in_array($step, SETUP_STEPS, true)): $i = array_search($step, SETUP_STEPS) + 1; ?><div class="text-xs text-mute"><?= e(t('setup.step', ['n' => $i, 'total' => count(SETUP_STEPS)])) ?> · <?= e(t('setup.steps.' . $step)) ?></div><?php endif; ?></div></div>
  <?php if ($step !== null && in_array($step, SETUP_STEPS, true)): $idx = array_search($step, SETUP_STEPS); ?>
  <div class="mb-6 flex gap-1.5"><?php foreach (SETUP_STEPS as $k => $s): ?><span class="h-1.5 flex-1 rounded-full <?= $k <= $idx ? 'bg-primary' : 'bg-mute/20' ?>"></span><?php endforeach; ?></div>
  <?php endif; ?>
<?php
}

function page_end(): void
{
    echo '</div></body></html>';
}

function field(string $name, string $label, string $value = '', string $type = 'text', string $extra = '', string $hint = ''): void
{
    echo '<div><label class="label" for="f_' . e($name) . '">' . e($label) . '</label><input class="input" id="f_' . e($name) . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '" ' . $extra . '>' . ($hint ? '<p class="hint">' . e($hint) . '</p>' : '') . '</div>';
}

function render_step(string $step, array $S, ?string $error, ?string $notice): void
{
    page_start(t('setup.title') . ' · ' . t('setup.steps.' . $step), $step);
    if ($error) echo '<div class="mb-4 flex items-start gap-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2.5 text-sm text-red-700 dark:text-red-300"><i class="bx bx-error-circle mt-0.5 text-base"></i><span>' . e($error) . '</span></div>';
    if ($notice) echo '<div class="mb-4 flex items-start gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2.5 text-sm text-emerald-700 dark:text-emerald-300"><i class="bx bx-check-circle mt-0.5 text-base"></i><span>' . e($notice) . '</span></div>';
    $csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrf()) . '">';
    $form = fn(string $extra = '') => '<form method="post" action="' . e(url('setup.php')) . '?step=' . e($step) . '" ' . $extra . ' class="space-y-4">' . $csrf;
    $back = fn(string $to) => '<a class="btn btn-ghost" href="' . e(url('setup.php')) . '?step=' . $to . '"><i class="bx bx-left-arrow-alt text-base"></i>' . e(t('setup.back')) . '</a>';

    echo '<div class="card card-pad">';
    switch ($step) {
        case 'welcome':
            echo '<h1 class="text-xl">' . e(t('setup.welcome.title')) . '</h1><p class="mt-2 text-mute">' . e(t('setup.welcome.text')) . '</p><ul class="mt-4 space-y-2">';
            foreach (['li1', 'li2', 'li3', 'li4'] as $li) echo '<li class="flex items-start gap-2"><i class="bx bx-check-circle mt-0.5 text-lg text-primary"></i><span>' . e(t('setup.welcome.' . $li)) . '</span></li>';
            echo '</ul><div class="mt-6"><a class="btn btn-primary" href="' . e(url('setup.php')) . '?step=requirements">' . e(t('setup.welcome.start')) . '<i class="bx bx-right-arrow-alt text-base"></i></a></div>';
            break;

        case 'requirements':
            $ini = fn(string $k): int => (int)(function (string $v): int { $u = strtolower(substr($v, -1)); $n = (int)$v; return $v === '-1' ? PHP_INT_MAX : match ($u) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; })((string)ini_get($k));
            $checks = [];
            foreach (['storage', 'storage/uploads', 'storage/sessions', 'storage/cache', 'storage/logs', 'storage/backups', 'storage/tmp'] as $d) $checks[] = [t('setup.req.writable', ['dir' => $d]), is_writable(APP_ROOT . "/$d"), '', true];
            $checks[] = [t('setup.req.writable', ['dir' => '.']), is_writable(APP_ROOT), '', true];
            $checks[] = [t('setup.req.memory'), $ini('memory_limit') >= 128 << 20, ini_get('memory_limit'), true];
            $checks[] = [t('setup.req.upload'), $ini('upload_max_filesize') >= 8 << 20 && $ini('post_max_size') >= 8 << 20, ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size'), false];
            $checks[] = [t('setup.req.https'), (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https', '', false];
            $checks[] = [t('setup.req.htaccess'), is_file(APP_ROOT . '/.htaccess'), '', false];
            $ok = true;
            foreach ($checks as [, $pass, , $required]) if (!$pass && $required) $ok = false;
            echo '<h1 class="text-xl">' . e(t('setup.req.title')) . '</h1><div class="mt-4 divide-y divide-line rounded-lg border border-line">';
            foreach ($checks as [$label, $pass, $info, $required]) {
                echo '<div class="flex items-center justify-between gap-3 px-3 py-2 text-sm"><span>' . e($label) . ($info ? ' <span class="text-xs text-mute">(' . e($info) . ')</span>' : '') . '</span>'
                    . ($pass ? '<span class="badge bg-emerald-500/10 text-emerald-600"><i class="bx bx-check"></i>' . e(t('setup.req.ok')) . '</span>' : ($required ? '<span class="badge bg-red-500/10 text-red-600"><i class="bx bx-x"></i>' . e(t('setup.req.fail')) . '</span>' : '<span class="badge bg-amber-500/10 text-amber-600"><i class="bx bx-error"></i>' . e(t('setup.req.warn')) . '</span>')) . '</div>';
            }
            echo '</div><p class="hint">' . e(t('setup.req.rewrite')) . '</p>';
            if (!$ok) echo '<p class="mt-3 text-sm text-red-600">' . e(t('setup.req.blocked')) . '</p>';
            echo '<div class="mt-6 flex items-center justify-between">' . $back('welcome') . '<div class="flex gap-2"><a class="btn btn-secondary" href="' . e(url('setup.php')) . '?step=requirements">' . e(t('setup.recheck')) . '</a>'
                . ($ok ? '<a class="btn btn-primary" href="' . e(url('setup.php')) . '?step=php">' . e(t('setup.next')) . '</a>' : '<button class="btn btn-primary" disabled>' . e(t('setup.next')) . '</button>') . '</div></div>';
            break;

        case 'php':
            $checks = [];
            $checks[] = [t('setup.req.php'), version_compare(PHP_VERSION, '8.3.0', '>='), t('setup.req.current', ['v' => PHP_VERSION])];
            foreach (['pdo_mysql', 'mbstring', 'openssl', 'sodium', 'curl', 'fileinfo', 'zip', 'dom', 'json', 'ctype'] as $ext) $checks[] = [t('setup.req.ext', ['ext' => $ext]), extension_loaded($ext), ''];
            $ok = !in_array(false, array_column($checks, 1), true);
            echo '<h1 class="text-xl">' . e(t('setup.php.title')) . '</h1><div class="mt-4 divide-y divide-line rounded-lg border border-line">';
            foreach ($checks as [$label, $pass, $info]) {
                echo '<div class="flex items-center justify-between gap-3 px-3 py-2 text-sm"><span>' . e($label) . ($info ? ' <span class="text-xs text-mute">(' . e($info) . ')</span>' : '') . '</span>'
                    . ($pass ? '<span class="badge bg-emerald-500/10 text-emerald-600"><i class="bx bx-check"></i>' . e(t('setup.req.ok')) . '</span>' : '<span class="badge bg-red-500/10 text-red-600"><i class="bx bx-x"></i>' . e(t('setup.req.fail')) . '</span>') . '</div>';
            }
            echo '</div>';
            if (!$ok) echo '<p class="mt-3 text-sm text-red-600">' . e(t('setup.req.blocked')) . '</p>';
            echo '<div class="mt-6 flex items-center justify-between">' . $back('requirements') . '<div class="flex gap-2"><a class="btn btn-secondary" href="' . e(url('setup.php')) . '?step=php">' . e(t('setup.recheck')) . '</a>'
                . ($ok ? '<a class="btn btn-primary" href="' . e(url('setup.php')) . '?step=database">' . e(t('setup.next')) . '</a>' : '<button class="btn btn-primary" disabled>' . e(t('setup.next')) . '</button>') . '</div></div>';
            break;

        case 'database':
            $c = $S['db'] ?? ['host' => 'localhost', 'port' => 3306, 'name' => '', 'user' => '', 'pass' => ''];
            echo '<h1 class="text-xl">' . e(t('setup.db.title')) . '</h1><p class="mt-1 text-mute">' . e(t('setup.db.text')) . '</p>' . $form();
            echo '<div class="mt-4 grid grid-cols-3 gap-3"><div class="col-span-2">'; field('host', t('setup.db.host'), (string)$c['host'], 'text', 'required'); echo '</div>'; field('port', t('setup.db.port'), (string)$c['port'], 'number'); echo '</div>';
            field('name', t('setup.db.name'), (string)$c['name'], 'text', 'required'); field('user', t('setup.db.user'), (string)$c['user'], 'text', 'required autocomplete="off"'); field('pass', t('setup.db.pass'), '', 'password', 'autocomplete="new-password"');
            if (($S['existing_tables'] ?? 0) || (isset($error) && $error === t('setup.db.existing'))) echo '<label class="flex items-start gap-2 rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm"><input type="checkbox" class="check mt-0.5" name="overwrite" value="1"><span>' . e(t('setup.db.overwrite')) . '</span></label>';
            echo '<div class="flex items-center justify-between pt-2">' . $back('requirements') . '<button class="btn btn-primary">' . e(t('setup.db.test')) . '</button></div></form>';
            break;

        case 'install':
            echo '<h1 class="text-xl">' . e(t('setup.install.title')) . '</h1><p class="mt-1 text-mute">' . e(t('setup.install.text')) . '</p>';
            if (!empty($S['db_version'])) echo '<p class="mt-2 text-sm text-emerald-600"><i class="bx bx-check-circle"></i> ' . e(t('setup.db.version', ['v' => $S['db_version']])) . '</p>';
            echo $form() . '<div class="flex items-center justify-between pt-2">' . $back('database') . '<button class="btn btn-primary">' . e(t('setup.install.run')) . '</button></div></form>';
            break;

        case 'smtp':
            $s = $S['smtp'] + ['host' => '', 'port' => 587, 'enc' => 'tls', 'user' => '', 'from' => '', 'from_name' => ''];
            echo '<h1 class="text-xl">' . e(t('setup.smtp.title')) . '</h1><p class="mt-1 text-mute">' . e(t('setup.smtp.text')) . '</p>' . $form();
            echo '<div class="mt-4 grid grid-cols-3 gap-3"><div class="col-span-2">'; field('host', t('setup.smtp.host'), (string)$s['host']); echo '</div>'; field('port', t('setup.smtp.port'), (string)$s['port'], 'number'); echo '</div>';
            echo '<div><label class="label">' . e(t('setup.smtp.enc')) . '</label><select class="select" name="enc">';
            foreach (['tls' => 'STARTTLS (Port 587)', 'ssl' => 'SSL/TLS (Port 465)', 'none' => 'Keine'] as $k => $l) echo '<option value="' . $k . '"' . ($s['enc'] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
            echo '</select></div>';
            field('user', t('setup.smtp.user'), (string)$s['user'], 'text', 'autocomplete="off"'); field('pass', t('setup.smtp.pass'), '', 'password', 'autocomplete="new-password"');
            field('from', t('setup.smtp.from'), (string)$s['from'], 'email'); field('from_name', t('setup.smtp.from_name'), (string)$s['from_name']);
            echo '<div class="rounded-lg border border-line bg-sunken p-3"><label class="label">' . e(t('setup.smtp.test_to')) . '</label><div class="flex gap-2"><input class="input" type="email" name="test_to" value="' . e(post('test_to', (string)($s['from'] ?? ''))) . '"><button class="btn btn-secondary" name="action" value="test" formnovalidate>' . e(t('setup.smtp.test')) . '</button></div></div>';
            echo '<div class="flex items-center justify-between pt-2">' . $back('install') . '<div class="flex gap-2"><button class="btn btn-primary" name="action" value="save">' . e(t('setup.smtp.save')) . '</button></div></div></form>';
            break;

        case 'general':
            $g = $S['general'] + ['base_url' => rtrim(abs_url(''), '/'), 'timezone' => 'Europe/Zurich', 'lazy_cron' => '1'];
            echo '<h1 class="text-xl">' . e(t('setup.general.title')) . '</h1>' . $form();
            echo '<div class="mt-4">'; field('base_url', t('setup.general.base_url'), (string)$g['base_url'], 'url', 'required', t('setup.general.base_url_hint')); echo '</div>';
            echo '<div><label class="label">' . e(t('setup.general.timezone')) . '</label><select class="select" name="timezone">';
            foreach (['Europe/Zurich', 'Europe/Berlin', 'Europe/Vienna', 'Europe/Paris', 'Europe/Rome', 'Europe/London', 'UTC'] as $tz) echo '<option' . ($g['timezone'] === $tz ? ' selected' : '') . '>' . e($tz) . '</option>';
            echo '</select></div><label class="flex items-start gap-2 text-sm"><input type="checkbox" class="check mt-0.5" name="lazy_cron" value="1"' . ($g['lazy_cron'] === '1' ? ' checked' : '') . '><span>' . e(t('setup.general.lazy')) . '</span></label>';
            echo '<div class="flex items-center justify-between pt-2">' . $back('smtp') . '<button class="btn btn-primary">' . e(t('setup.next')) . '</button></div></form>';
            break;

        case 'branding':
            $b = $S['brand'] + Branding::DEFAULTS;
            echo '<h1 class="text-xl">' . e(t('setup.brand.title')) . '</h1><p class="mt-1 text-mute">' . e(t('setup.brand.text')) . '</p>' . $form('enctype="multipart/form-data"');
            echo '<div class="mt-4">'; field('brand_name', t('setup.brand.name'), (string)$b['brand_name'], 'text', 'required maxlength="60"'); echo '</div>';
            echo '<div class="grid grid-cols-3 gap-3">';
            foreach (['brand_primary' => 'primary', 'brand_secondary' => 'secondary', 'brand_accent' => 'accent'] as $k => $l) echo '<div><label class="label">' . e(t('setup.brand.' . $l)) . '</label><input class="h-9 w-full cursor-pointer rounded-lg border border-line bg-surface p-1" type="color" name="' . $k . '" value="' . e((string)$b[$k]) . '"></div>';
            echo '</div><div><label class="label">' . e(t('setup.brand.theme')) . '</label><select class="select" name="brand_theme">';
            foreach (['system', 'light', 'dark'] as $th) echo '<option value="' . $th . '"' . ($b['brand_theme'] === $th ? ' selected' : '') . '>' . e(t('setup.brand.theme_' . $th)) . '</option>';
            echo '</select></div><div class="grid grid-cols-1 gap-3 sm:grid-cols-3">';
            foreach (['logo' => 'logo', 'login_logo' => 'login_logo', 'favicon' => 'favicon'] as $k => $l) echo '<div><label class="label">' . e(t('setup.brand.' . $l)) . '</label><input class="block w-full text-xs file:mr-2 file:rounded-md file:border-0 file:bg-sunken file:px-2 file:py-1.5 file:text-xs" type="file" name="' . $k . '" accept="image/png,image/jpeg,image/webp,image/gif"></div>';
            echo '</div>'; field('brand_footer', t('setup.brand.footer'), (string)$b['brand_footer']); field('brand_mail_sender', t('setup.brand.mail_sender'), (string)$b['brand_mail_sender']);
            echo '<div class="flex items-center justify-between pt-2">' . $back('general') . '<button class="btn btn-primary">' . e(t('setup.next')) . '</button></div></form>';
            break;

        case 'account':
            echo '<h1 class="text-xl">' . e(t('setup.account.title')) . '</h1><p class="mt-1 text-mute">' . e(t('setup.account.text')) . '</p>' . $form();
            echo '<div class="mt-4">'; field('name', t('setup.account.name'), post('name'), 'text', 'required maxlength="120" autocomplete="name"'); echo '</div>';
            field('email', t('setup.account.email'), post('email', (string)($S['smtp']['from'] ?? '')), 'email', 'required autocomplete="email"'); field('workspace', t('setup.account.workspace'), post('workspace', 'Allgemein'), 'text', 'maxlength="120"');
            echo '<div class="flex items-center justify-between pt-2">' . $back('branding') . '<button class="btn btn-primary"><i class="bx bx-check text-base"></i>' . e(t('setup.account.create')) . '</button></div></form>';
            break;

        case 'finish':
            $secret = (string)($S['cron_secret'] ?? '');
            $base = rtrim((string)$S['general']['base_url'], '/');
            $removed = @unlink(__FILE__);
            echo '<div class="text-center"><span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-500/15 text-3xl text-emerald-600"><i class="bx bx-check"></i></span><h1 class="mt-3 text-xl">' . e(t('setup.finish.title')) . '</h1><p class="mt-1 text-mute">' . e(t('setup.finish.text')) . '</p></div>';
            echo '<div class="mt-5 rounded-lg border border-line bg-sunken p-3"><div class="text-sm font-medium">' . e(t('setup.finish.cron_title')) . '</div><p class="hint">' . e(t('setup.finish.cron_text')) . '</p><code class="mt-2 block break-all rounded-md bg-surface p-2 text-xs">' . e($base . '/cron/all?key=' . $secret) . '</code><p class="hint">' . e(t('setup.finish.cron_secret')) . '</p></div>';
            echo '<p class="mt-4 text-sm text-mute"><i class="bx bx-shield-quarter"></i> ' . e(t('setup.finish.secured')) . ' ' . e($removed ? t('setup.finish.deleted') : t('setup.finish.delete_hint')) . '</p>';
            echo '<div class="mt-5 text-center"><a class="btn btn-primary" href="' . e(url('')) . '">' . e(t('setup.finish.open')) . '</a></div>';
            unset($_SESSION['setup']);   // Geheimnisse (Cron-URL, DB-Zugang) werden nur einmal angezeigt
            break;
    }
    echo '</div>';
    page_end();
}
