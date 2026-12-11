<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) define('APP_ROOT', dirname(__DIR__));

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

if (PHP_VERSION_ID < 80300) {
    http_response_code(500);
    exit('PHP 8.3 oder neuer wird benötigt.');
}

spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'VT\\')) return;
    $f = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, 3)) . '.php';
    if (is_file($f)) require $f;
});

require_once APP_ROOT . '/app/Core/helpers.php';
require_once APP_ROOT . '/app/Core/Http.php';

date_default_timezone_set('Europe/Zurich');

VT\Core\Lang::load();
