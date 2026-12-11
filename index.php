<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

use VT\Core\{Auth, Config, DB, HttpError, Request, Router, Security, View};
use VT\Services\CronService;

// ---- Installation prüfen
if (!Config::load()) {
    header('Location: ' . base_path() . '/setup.php');
    exit;
}

date_default_timezone_set((string)Config::get('timezone', 'Europe/Zurich'));

try {
    DB::connect((string)Config::get('db_host'), (string)Config::get('db_name'), (string)Config::get('db_user'), (string)Config::get('db_pass'), (int)Config::get('db_port', 3306));
} catch (Throwable $e) {
    http_response_code(503);
    error_log('DB-Verbindung fehlgeschlagen: ' . $e->getMessage());
    exit('Datenbankverbindung nicht möglich. Bitte Konfiguration prüfen.');
}

$req = new Request();

// ---- Wartungsmodus (Updater)
if (is_file(APP_ROOT . '/storage/maintenance.flag') && !str_starts_with($req->path, '/cron/')) {
    http_response_code(503);
    header('Retry-After: 120');
    if ($req->isApi()) json_out(['error' => ['code' => 'maintenance', 'message' => t('err.maintenance')]], 503);
    echo View::partial('layout/maintenance');
    exit;
}

$router = new Router();
(require APP_ROOT . '/app/routes.php')($router);

try {
    // Ausstehende Migrationen (z. B. nach manuellem Dateiupdate) automatisch anwenden
    if (!is_file(APP_ROOT . '/storage/cache/migrated-' . Config::version())) {
        VT\Core\Migrator::run();
        @file_put_contents(APP_ROOT . '/storage/cache/migrated-' . Config::version(), '1');
    }

    Auth::resolve($req);
    $match = $router->match($req);
    if (!$match) throw new HttpError(404, t('err.not_found'), 'not_found');
    [$handler, $params, $opts] = $match;
    $req->params = $params;

    $public = !empty($opts['public']);
    if (!$public && !Auth::user()) {
        if ($req->isApi()) throw new HttpError(401, t('err.unauthenticated'), 'unauthenticated');
        $_SESSION['after_login'] = $req->method === 'GET' ? $req->path . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '') : '/';
        header('Location: ' . url('login'));
        exit;
    }

    // CSRF: für alle zustandsändernden Anfragen mit Session-Authentifizierung
    if (!in_array($req->method, ['GET', 'HEAD', 'OPTIONS'], true) && empty($opts['nocsrf']) && Auth::apiKeyId() === null) {
        Auth::checkCsrf($req);
    }

    // Rate-Limiting API
    if ($req->isApi() && Auth::user()) {
        $rk = Auth::apiKeyId() !== null ? 'api:k' . Auth::apiKeyId() : 'api:u' . Auth::id();
        $limit = Auth::apiKeyId() !== null ? 120 : 600;
        if (!Security::hit($rk, $limit, 60)) {
            header('Retry-After: 60');
            throw new HttpError(429, t('err.rate'), 'rate_limited');
        }
        header('X-RateLimit-Limit: ' . $limit);
        header('X-RateLimit-Remaining: ' . Security::remaining($rk, $limit));
    }

    $result = is_array($handler) ? $handler[0]::{$handler[1]}($req, $params) : $handler($req, $params);

    if ($req->isApi()) {
        if (Auth::apiKeyId() !== null) {
            DB::exec('UPDATE vt_api_keys SET last_used_at=? WHERE id=?', [now(), Auth::apiKeyId()]);
            DB::insert('vt_api_log', ['key_id' => Auth::apiKeyId(), 'method' => $req->method, 'path' => mb_substr($req->path, 0, 255), 'status' => 200, 'ip' => client_ip()]);
        }
        json_out(['data' => $result]);
    }
    if (is_array($result)) json_out(['data' => $result]);

    register_shutdown_function(fn() => CronService::lazy());
} catch (HttpError $e) {
    if (Auth::apiKeyId() !== null) {
        try { DB::insert('vt_api_log', ['key_id' => Auth::apiKeyId(), 'method' => $req->method, 'path' => mb_substr($req->path, 0, 255), 'status' => $e->status, 'ip' => client_ip()]); } catch (Throwable) {}
    }
    if ($req->isApi() || str_contains($req->header('Accept'), 'application/json') || $req->header('X-Requested-With') === 'fetch') {
        json_out(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()] + $e->extra], $e->status);
    }
    http_response_code($e->status);
    echo View::partial('layout/error', ['status' => $e->status, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log($e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if ($req->isApi() || str_contains($req->header('Accept'), 'application/json') || $req->header('X-Requested-With') === 'fetch') {
        json_out(['error' => ['code' => 'server_error', 'message' => t('err.server')]], 500);
    }
    http_response_code(500);
    echo View::partial('layout/error', ['status' => 500, 'message' => t('err.server')]);
}
