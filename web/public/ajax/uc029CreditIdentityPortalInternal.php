<?php
declare(strict_types=1);

/**
 * UC-029 protected backend-only Moodle -> WEB -> SIF identity proof.
 * This endpoint does NOT log the student into WEB and does NOT serve a wallet.
 * A signed portal assertion alone is not a browser authentication session.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST') {
    header('Allow: POST');
    http_response_code(405); echo '{"ok":false}'; return;
}
try {
    if (getenv('UC029_IDENTITY_WEB_ENABLED') !== '1'
        || getenv('SIF_ENV') !== 'development'
        || getenv('WEB_DB_NAME') !== 'web_dev'
        || !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
        || ($_SERVER['HTTP_HOST'] ?? null) !== 'web-dev.prisma.cat') {
        throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
    }
    $length = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (!is_string($length) || !ctype_digit($length)
        || (int) $length < 30 || (int) $length > 1024) {
        throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
    }
    $body = file_get_contents('php://input', false, null, 0, 1025);
    if (!is_string($body) || strlen($body) !== (int) $length) {
        throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
    }
    require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
        ? __DIR__ . '/../../app/PrismaWebLayout.php'
        : __DIR__ . '/../PrismaWebLayout.php');
    require_once PrismaWebLayout::path('inc/Uc029CreditIdentityHandoff.php');
    require_once PrismaWebLayout::path('inc/Uc029CreditIdentityReplay.php');
    require_once PrismaWebLayout::path('inc/Uc029CreditIdentitySifClient.php');
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    $secret = getenv('UC029_PORTAL_WEB_HMAC_SECRET');
    $campusOrigin = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
    if (!is_string($secret) || !is_string($campusOrigin)) {
        throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
    }
    $claim = Uc029CreditIdentityHandoff::verify(
        $body, $_SERVER, 'development', 'web-dev.prisma.cat', $campusOrigin, $secret
    );
    $config = WebDatabaseConfig::read();
    $db = new mysqli($config['host'], $config['user'],
        $config['password'], $config['name'], $config['port']);
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) {
        throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
    }
    try {
        // Durable nonce claim precedes any SIF request. No fallback or retry.
        Uc029CreditIdentityReplay::claimMysql($db, $claim['nonce'], $claim['exp']);
    } finally {
        $db->close();
    }
    (new Uc029CreditIdentitySifClient())->assertHolder($claim);
    // No NIF, Moodle ID, credit UUID, balance, token or identity cookie in response.
    echo '{"ok":true,"verified":true}';
} catch (Throwable $ignored) {
    http_response_code((int) $ignored->getCode() === 403 ? 403 : 503);
    echo '{"ok":false}';
}
