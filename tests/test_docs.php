<?php
// Prüft, dass jede API-Route dokumentiert ist und keine Dokumentation ohne Route existiert.
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/app/bootstrap.php';
use VT\Core\ApiDocs;
$src = file_get_contents(APP_ROOT . '/app/routes.php');
preg_match_all('/\$r->(get|post|put|patch|delete)\("\$a(\/[^"]*)"/', $src, $m, PREG_SET_ORDER);
$routes = array_map(fn($x) => strtoupper($x[1]) . ' ' . $x[2], $m);
$docs = ApiDocs::keys();
$missing = array_diff($routes, $docs); $extra = array_diff($docs, $routes);
foreach ($missing as $x) echo "NICHT DOKUMENTIERT: $x\n";
foreach ($extra as $x) echo "OHNE ROUTE: $x\n";
if ($missing || $extra) exit(1);
echo count($routes) . " API-Routen, alle dokumentiert\n";
