<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('UC130_METHOD', 405);
    }
    require_once dirname(__DIR__, 2) . '/uc130/HttpBootstrap.php';
    Uc130HttpBootstrap::authenticate();
    // Navigation only: UC107 owns enrolment validation, capacity, duplicate
    // protection, credentials and any notifications. No new enrolment is made
    // here and an unsuccessful commercial association never cancels it.
    $target = getenv('PRISMA_UC130_WEB_UC107_URL');
    $parts = is_string($target) ? parse_url($target) : false;
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
        || ($parts['host'] ?? '') !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || isset($parts['port'])
        || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || preg_match('/[\x00-\x20\x7f\\\\]/', $target)) {
        throw new RuntimeException('UC130_UC107_UNAVAILABLE', 503);
    }
    header('Location: ' . $target, true, 303);
} catch (Throwable $error) {
    $status = in_array($error->getCode(), [401,403,405], true) ? $error->getCode() : 503;
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $status === 503 ? 'El circuit de matrícula UC-107 no està configurat. No s’ha creat cap matrícula.'
        : 'No es pot accedir al circuit de matrícula amb aquesta petició.';
}
