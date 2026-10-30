<?php

require dirname(__DIR__) . '/src/autoload.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
header('Content-Security-Policy: ' . \Prisma\Sif\Http\PayBrowserPrivacy::policy(trim((string) getenv('SIF_ENV'))));

$router = new \Prisma\Sif\Http\PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$route = $router->resolve($_SERVER['REQUEST_URI'] ?? '/', $_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($route['status'] !== 200) {
    http_response_code($route['status']);
    if (isset($route['allow'])) header('Allow: ' . $route['allow']);
    exit;
}

// PAY-DEV must never run the old CURS/REGAL V1 fiscal/WEB mutators.
// A signed V1 notification needs separate private reconciliation, not an ACK.
// The canonical /api/redsys/callback.php route remains untouched.
$devHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if ($devHost === 'pay-dev.prisma.cat' &&
    in_array($route['file'] ?? '', [
        'realitzaPagamentAutomatic.php',
        'realitzaPagamentRegalAutomatic.php',
    ], true)
) {
    header('Retry-After: 3600');
    http_response_code(503);
    exit('Legacy callback not accepted on PAY-DEV.');
}

if (\Prisma\Sif\Http\PayBrowserPrivacy::exchange($route, $_SERVER['REQUEST_URI'] ?? '/', $_SERVER['REQUEST_METHOD'] ?? 'GET')) exit;

// Load the existing private configuration loader, also used by native SIF APIs.
require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
$configuredRoot = trim((string) getenv('SIF_PAY_WEB_ROOT'));
$runtime = $configuredRoot === '' ? false : realpath($configuredRoot);
$public = realpath(__DIR__);
if ($runtime === false || $runtime === $public
    || str_starts_with(str_replace('\\', '/', $runtime) . '/', str_replace('\\', '/', $public) . '/')
) {
    http_response_code(503);
    exit('El servei de pagament no està disponible temporalment.');
}
$file = realpath($runtime . '/' . $route['file']);
if ($file === false || !str_starts_with($file, $runtime . DIRECTORY_SEPARATOR)) {
    http_response_code(503);
    exit('El servei de pagament no està disponible temporalment.');
}
if (isset($route['type'])) {
    header('Content-Type: ' . $route['type']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') readfile($file);
    exit;
}
if ($route['key'] !== null) $_GET['key'] = $route['key'];
// Legacy AJAX includes use ../; page includes use ./.
chdir(dirname($file));
try {
    require $file;
} catch (\Throwable $exception) {
    error_log('PAY checkout failure: ' . get_class($exception));
    http_response_code(500);
    echo 'El servei de pagament no està disponible temporalment.';
}
