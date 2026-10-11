<?php

require dirname(__DIR__) . '/src/autoload.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$router = new \Prisma\Sif\Http\PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$route = $router->resolve($_SERVER['REQUEST_URI'] ?? '/', $_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($route['status'] !== 200) {
    http_response_code($route['status']);
    if (isset($route['allow'])) header('Allow: ' . $route['allow']);
    exit;
}

// Activació exclusiva del router checkout legacy, independent del SIF i dels
// CUTOVER Redsys. Per defecte cap handler públic de PAY legacy s'executa.
$payWebEnabled = filter_var(
    getenv('SIF_PAY_WEB_ROUTER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
if (!$payWebEnabled) {
    http_response_code(503);
    header('Retry-After: 3600');
    exit('El servei de confirmació i pagament no està activat.');
}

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
// Un checkout privat ha de provenir de la promoció canònica controlada.
if (!is_file($runtime . '/.pay-stage-manifest.json')) {
    http_response_code(503);
    exit('El servei de confirmació i pagament no està preparat.');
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
