<?php
// This guard intentionally parses on PHP7.4, before loading PHP8.4 classes.
if (function_exists('ini_set')) @ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
// no-referrer makes browser form POSTs send Origin:null and fail our guard.
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
if (PHP_VERSION_ID < 80400) {
    http_response_code(503);
    echo '{"status":"PHP_8_4_REQUIRED","login_verified":false}';
    exit;
}
if (!is_file(dirname(__DIR__) . '/app/IntranetDevEnvironmentCheck.php')) {
    http_response_code(503);
    echo '{"status":"CHECK_PACKAGE_INCOMPLETE","login_verified":false}';
    exit;
}
require_once dirname(__DIR__) . '/app/IntranetDevEnvironmentCheck.php';
IntranetDevEnvironmentCheck::serve();
