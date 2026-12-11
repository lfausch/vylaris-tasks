<?php
// Router für den PHP-Entwicklungsserver (php -S ... tests/router.php) – bildet die .htaccess-Regeln nach.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/..' . $path;
if (preg_match('#^/(app|database|storage|build|tests|docs)(/|$)#', $path)) { http_response_code(403); exit('Forbidden'); }
if ($path !== '/' && is_file($file) && !str_ends_with($path, '.php')) return false;
if ($path === '/setup.php' && is_file(__DIR__ . '/../setup.php')) { require __DIR__ . '/../setup.php'; return; }
require __DIR__ . '/../index.php';
