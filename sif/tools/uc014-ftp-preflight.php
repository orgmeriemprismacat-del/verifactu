<?php

declare(strict_types=1);

/**
 * UC-014 read-only, FTP-only release preflight for PAY-DEV/PAY-PRE.
 *
 * Versioned source is deliberately OUTSIDE sif/public/.
 * Manually copy to <htdocs>/public/uc014-ftp-preflight.php via FTPS,
 * create <htdocs>/private/config/uc014-ftp-preflight.token (>=32 chars),
 * use HTTPS GET + token-protected POST, then DELETE both files via FTPS.
 *
 * No SQL, no migrations, no payment, no bank/AEAT network calls,
 * no CLI, no execution of destructive test suites, no display of secrets.
 */
ini_set('display_errors', '0');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function uc014FtpRespond(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$hostEnv = [
    'pay-dev.prisma.cat' => 'development',
    'pay-pre.prisma.cat' => 'preproduction',
];
if (!$https || !isset($hostEnv[$host])) {
    uc014FtpRespond(404, ['ok' => false, 'error' => 'NOT_FOUND']);
    return;
}

$sifRoot = realpath(dirname(__DIR__));
if ($sifRoot === false || !is_file($sifRoot . '/config/sif.php')
    || !is_file($sifRoot . '/src/autoload.php')) {
    uc014FtpRespond(503, ['ok' => false, 'error' => 'SIF_RUNTIME_NOT_FOUND']);
    return;
}

$tokenPath = $sifRoot . '/private/config/uc014-ftp-preflight.token';
if (!is_file($tokenPath) || !is_readable($tokenPath)) {
    uc014FtpRespond(404, ['ok' => false, 'error' => 'NOT_FOUND']);
    return;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8">';
    echo '<title>UC-014 · Preflight FTP</title><body>';
    echo '<h1>UC-014 · comprovació de fitxers PAY (només lectura)</h1>';
    echo '<p>Aquesta pàgina NO executa tests MySQL, NO cobra i NO invoca Redsys.</p>';
    echo '<form method="post" autocomplete="off"><label>Token privat ';
    echo '<input type="password" name="token" minlength="32" maxlength="256" autocomplete="off" required></label> ';
    echo '<button type="submit">Comprovar</button></form></body></html>';
    return;
}
if ($method !== 'POST') {
    uc014FtpRespond(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    return;
}

$expectedToken = trim((string) file_get_contents($tokenPath));
$providedToken = $_POST['token'] ?? null;
if (strlen($expectedToken) < 32 || strlen($expectedToken) > 256
    || !is_string($providedToken) || strlen($providedToken) > 256
    || !hash_equals($expectedToken, $providedToken)) {
    uc014FtpRespond(403, ['ok' => false, 'error' => 'NOT_AUTHORIZED']);
    return;
}

try {
    $config = require $sifRoot . '/config/sif.php';
    $environment = strtolower(trim((string) ($config['env'] ?? '')));
    if ($environment !== $hostEnv[$host]) {
        uc014FtpRespond(403, ['ok' => false, 'error' => 'HOST_ENV_MISMATCH']);
        return;
    }

    $callback = (string) getenv('SIF_REDSYS_CALLBACK_URL');
    $expectedCallback = 'https://' . $host . '/api/redsys/callback.php';
    $payWebRoot = realpath((string) getenv('SIF_PAY_WEB_ROOT'));
    $paths = [
        'course_intent_endpoint' => $sifRoot . '/public/api/redsys/course-intent.php',
        'callback_endpoint' => $sifRoot . '/public/api/redsys/callback.php',
        'course_intent_service' => $sifRoot . '/src/Service/RedsysCoursePaymentIntentService.php',
        'callback_service' => $sifRoot . '/src/Service/RedsysCallbackService.php',
        'callback_worker' => $sifRoot . '/src/Service/RedsysCallbackWorker.php',
        'course_invoice_service' => $sifRoot . '/src/Service/RedsysCourseInvoiceService.php',
    ];
    if ($payWebRoot !== false && is_dir($payWebRoot)) {
        $paths += [
            'checkout_payment_page' => $payWebRoot . '/pagina_efectuar_pagament_automatic.php',
            'checkout_form' => $payWebRoot . '/PagamentCursAutomatic.php',
            'checkout_post_guard' => $payWebRoot . '/CourseCheckoutPostGuard.php',
            'checkout_token' => $payWebRoot . '/CourseCheckoutToken.php',
            'course_intent_client' => $payWebRoot . '/SifRedsysCourseIntentClient.php',
            'jasom_gate' => $payWebRoot . '/inc/JasomNovicePaymentGate.php',
        ];
    }

    $files = [];
    foreach ($paths as $name => $file) {
        $exists = is_file($file) && is_readable($file);
        $parseable = false;
        if ($exists && str_ends_with($file, '.php')) {
            try {
                token_get_all((string) file_get_contents($file), TOKEN_PARSE);
                $parseable = true;
            } catch (ParseError) {
                $parseable = false;
            }
        }
        $files[$name] = [
            'present' => $exists,
            'php_syntax_ok' => $parseable,
            'sha256' => $exists ? hash_file('sha256', $file) : null,
        ];
    }

    $extensions = [];
    foreach (['pdo_mysql', 'mysqli', 'curl', 'openssl', 'mbstring'] as $extension) {
        $extensions[$extension] = extension_loaded($extension);
    }
    $cutoverFlag = filter_var((string) (getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') ?: '0'), FILTER_VALIDATE_BOOLEAN);
    $drainFlag = filter_var((string) (getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') ?: '0'), FILTER_VALIDATE_BOOLEAN);

    $checks = [
        'runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
        'private_checkout_root_present' => $payWebRoot !== false,
        'callback_same_environment' => hash_equals($expectedCallback, $callback),
        'expected_pay_host_matches' => hash_equals(
            $host, strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')))
        ),
        'cutover_flags_consistent' => $cutoverFlag === $drainFlag,
        'files_present_and_php_parseable' => count($files) === 12
            && count(array_filter($files, static fn (array $f): bool => $f['present'] && $f['php_syntax_ok'])) === 12,
        'required_php_extensions' => !in_array(false, $extensions, true),
    ];
    $ok = !in_array(false, $checks, true);
    uc014FtpRespond($ok ? 200 : 422, [
        'ok' => $ok,
        'scope' => 'READ_ONLY_FTP_RELEASE_PREFLIGHT_NOT_E2E',
        'environment' => $environment,
        'host' => $host,
        'cutover_enabled' => $cutoverFlag,
        'legacy_drain_confirmed' => $drainFlag,
        'checks' => $checks,
        'php_extensions' => $extensions,
        'source_files' => $files,
        'database_queries_sent' => false,
        'remote_requests_sent' => false,
        'tests_executed' => false,
        'production_authorized' => false,
    ]);
} catch (Throwable) {
    uc014FtpRespond(500, ['ok' => false, 'error' => 'READ_ONLY_PREFLIGHT_FAILED']);
}
