<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/Uc108Http.php';
$originalServer = $_SERVER;
$originalGet = $_GET;
$originalOrigin = getenv('WEB_ALLOWED_ORIGINS');
$originalEnv = getenv('SIF_ENV');
function expectAllowed(bool $allowed): void {
    try {
        Uc108Http::authorize();
        if (!$allowed) throw new LogicException('Unexpected authorized request');
    } catch (RuntimeException $error) {
        if ($allowed || $error->getCode() !== 403) throw $error;
    }
}
try {
    putenv('SIF_ENV=production');
    $_GET = [];
    $_SERVER = ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'www.prisma.cat',
        'HTTP_ORIGIN' => 'https://www.prisma.cat', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    putenv('WEB_ALLOWED_ORIGINS');
    expectAllowed(true);
    putenv('WEB_ALLOWED_ORIGINS=https://web-dev.prisma.cat');
    expectAllowed(false); // reproduce the stale explicit allowlist
    putenv('WEB_ALLOWED_ORIGINS=https://www.prisma.cat;https://prisma.cat');
    expectAllowed(true);
    $_SERVER['HTTP_ORIGIN'] = 'https://web-dev.prisma.cat';
    expectAllowed(false);
    $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
    expectAllowed(false);
    $_SERVER['HTTP_ORIGIN'] = 'https://www.prisma.cat';
    $_SERVER['HTTP_X_REQUESTED_WITH'] = '';
    expectAllowed(false);
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    expectAllowed(false);
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
    $_SERVER['HTTP_HOST'] = 'prisma.cat';
    $_SERVER['HTTP_ORIGIN'] = 'https://prisma.cat';
    expectAllowed(true);
} finally {
    $_SERVER = $originalServer;
    $_GET = $originalGet;
    putenv($originalOrigin === false ? 'WEB_ALLOWED_ORIGINS' : 'WEB_ALLOWED_ORIGINS='.$originalOrigin);
    putenv($originalEnv === false ? 'SIF_ENV' : 'SIF_ENV='.$originalEnv);
}
echo "WEB PROD AJAX origin: default, stale DEV allowlist, explicit PROD allowlist and foreign denial PASS\n";
