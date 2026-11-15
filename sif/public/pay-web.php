<?php

require dirname(__DIR__) . '/src/autoload.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
header('Content-Security-Policy: ' . \Prisma\Sif\Http\PayBrowserPrivacy::policy(trim((string) getenv('SIF_ENV'))));

// UC-1764: on-demand code endpoints live on PAY, never on the public WEB host.
// They use the already configured SIF + read-only WEB DB connectors, no new WEB
// database credentials or post-payment SMTP jobs.
$paymentAccessPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$paymentAccessActions = [
    '/sollicitarCodiPagament/' => 'request',
    '/verificarCodiPagament/' => 'verify',
    '/estatCodiPagament/' => 'status',
];
if (is_string($paymentAccessPath) && isset($paymentAccessActions[$paymentAccessPath])) {
    header('Content-Type: application/json; charset=utf-8');
    if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'
        || !\Prisma\Sif\Service\PaymentAccessOtpService::enabled()) {
        http_response_code(404);
        echo '{"ok":false,"error":"UNAVAILABLE"}';
        exit;
    }
    $hosts = ['development' => 'pay-dev.prisma.cat', 'test' => 'pay-test.prisma.cat',
        'preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'];
    $host = $hosts[(string) getenv('SIF_ENV')] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ($_SERVER['HTTP_HOST'] ?? '') !== $host
        || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . $host
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
        http_response_code(403);
        echo '{"ok":false,"error":"ACCESS_DENIED"}';
        exit;
    }
    $otpStage = 'INPUT';
    $service = null;
    $action = $paymentAccessActions[$paymentAccessPath];
    try {
        $token = $_POST['checkout_token'] ?? null;
        if (!is_string($token) || strlen($token) > 256) {
            throw new RuntimeException('PAYMENT_OTP_TOKEN_REQUIRED', 403);
        }
        $otpStage = 'CONFIG';
        $config = require dirname(__DIR__) . '/config/sif.php';
        $otpStage = 'SIF_CONNECTION';
        $sifDb = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $otpStage = 'WEB_CONNECTION';
        $webDb = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $otpStage = 'OTP_SERVICE';
        $service = new \Prisma\Sif\Service\PaymentAccessOtpService(
            $sifDb, $webDb, $config
        );
        if ($action === 'request') {
            $result = $service->request($token);
        } elseif ($action === 'verify') {
            $code = $_POST['code'] ?? null;
            $result = $service->verify($token, is_string($code) ? $code : '');
        } else {
            $result = $service->status($token);
        }
        echo json_encode($result, JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        $status = $error instanceof RuntimeException ? (int) $error->getCode() : 503;
        if (!in_array($status, [403, 409, 422, 429, 503], true)) $status = 503;
        http_response_code($status);
        // The reference is random and has no connection to any personal data.
        // Detailed cause is logged privately, never returned over HTTP.
        $trace = bin2hex(random_bytes(8));
        header('X-Prisma-Payment-Access-Trace: ' . $trace);
        if ($status === 503) {
            $stage = $service instanceof \Prisma\Sif\Service\PaymentAccessOtpService
                ? $service->diagnosticStage() : $otpStage;
            $known = [
                'PAYMENT_OTP_SECRET_MISSING' => 'OTP_SECRET_MISSING',
                'PAYMENT_OTP_DEV_QA_ADDRESS_UNAVAILABLE' => 'QA_RECIPIENT_MISSING',
                'Legacy course SMTP source requires independent DEV read' => 'SMTP_SOURCE_INVALID',
                'Legacy course SMTP WEB database target invalid' => 'SMTP_WEB_DB_MISMATCH',
                'Legacy course SMTP profile cannot be read' => 'SMTP_PROFILE_QUERY',
                'Legacy course SMTP profile missing or overlapping' => 'SMTP_PROFILE_NOT_UNIQUE',
                'Legacy course SMTP profile malformed' => 'SMTP_PROFILE_FORMAT',
                'Legacy course SMTP profile credentials invalid' => 'SMTP_PROFILE_INVALID',
                'PAYMENT_OTP_DELIVERY_UNAVAILABLE' => 'SMTP_OR_EVIDENCE',
            ];
            $reason = $error instanceof \PDOException ? 'DATABASE_FAILURE'
                : ($known[$error->getMessage()] ?? 'UNCLASSIFIED');
            error_log('UC1764_OTP_FAILED trace=' . $trace
                . ' action=' . $action . ' stage=' . $stage
                . ' reason=' . $reason);
        }
        echo json_encode(['ok' => false, 'error' => 'ACCESS_UNAVAILABLE',
            'reference' => $trace], JSON_THROW_ON_ERROR);
    }
    exit;
}

$router = new \Prisma\Sif\Http\PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
$route = $router->resolve($_SERVER['REQUEST_URI'] ?? '/', $_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($route['status'] !== 200) {
    http_response_code($route['status']);
    if (isset($route['allow'])) header('Allow: ' . $route['allow']);
    exit;
}
// If a release accidentally enables the OTP flag outside DEV, stop the
// affected CURS path instead of silently falling back to name/DNI identity.
if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
    && !\Prisma\Sif\Service\PaymentAccessOtpService::enabled()
    && in_array($route['file'] ?? '', [
        'pagina_pagament_automatic.php',
        'ajax/mostrar_pagina_pagament_automatic.php',
        'pagina_confirmar_facturacio_automatic.php',
        'pagina_efectuar_pagament_automatic.php',
    ], true)) {
    http_response_code(503);
    exit('Aquest accés al pagament no està disponible en aquest entorn.');
}


// Authenticate BEFORE any fiscal page reads personal information or creates
// a Redsys intent. A verified email proves access only to this one enrollment.
if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
    && \Prisma\Sif\Service\PaymentAccessOtpService::enabled()
    && in_array($route['file'] ?? '', [
        'pagina_confirmar_facturacio_automatic.php',
        'pagina_efectuar_pagament_automatic.php',
    ], true)) {
    try {
        $token = $_POST['checkout_token'] ?? null;
        if (!is_string($token)) throw new RuntimeException('PAYMENT_OTP_TOKEN_REQUIRED', 403);
        $config = require dirname(__DIR__) . '/config/sif.php';
        $service = new \Prisma\Sif\Service\PaymentAccessOtpService(
            \Prisma\Sif\Database\ConnectionFactory::make($config),
            \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config), $config
        );
        $GLOBALS['prisma_payment_verified_payer'] = $service->verifiedPayer($token);
    } catch (Throwable $error) {
        http_response_code(403);
        exit('Cal verificar el codi temporal abans de consultar les dades fiscals o pagar.');
    }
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
    error_log('PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY');
    http_response_code(503);
    exit('El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.');
}
$file = realpath($runtime . '/' . $route['file']);
if ($file === false || !str_starts_with($file, $runtime . DIRECTORY_SEPARATOR)) {
    // The route is allowlisted; do not log a private root or browser token.
    error_log('PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY file=' . $route['file']);
    http_response_code(503);
    exit('El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.');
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
    // Only PHP checkout routes need the scoped WEB DB bridge; static assets do not.
    \Prisma\Sif\Http\PayCheckoutWebDatabaseEnvironment::apply();
    require $file;
} catch (\Throwable $exception) {
    $code = $exception instanceof \RuntimeException
        && str_starts_with($exception->getMessage(), 'PAY_WEB_DB_RUNTIME_')
        ? $exception->getMessage() : 'UNCLASSIFIED';
    $sqlStateDetail = '';
    if ($exception instanceof \mysqli_sql_exception) {
        // Numeric MySQL diagnostics only: no query text, credentials, or PII.
        $code = 'MYSQL_ERRNO_' . max(0, (int) $exception->getCode());
        $sqlState = $exception->getSqlState();
        if (preg_match('/^[A-Z0-9]{5}$/D', $sqlState) === 1) {
            $sqlStateDetail = ' sqlstate=' . $sqlState;
        }
    }
    error_log('PAY checkout failure: ' . get_class($exception) . ' reason=' . $code
        . $sqlStateDetail . ' file=' . $route['file']);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.';
}
