<?php
declare(strict_types=1);

/**
 * Authenticated Moodle-only UC-029 server-to-server proof request.
 * Headless first slice: confirms a SIF-attested account binding, not a
 * browser login or a real credit balance. No personal ID enters a URL.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
try {
    if (($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('UC029_PORTAL_DENIED', 405);
    }
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
        && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin') {
        throw new RuntimeException('UC029_PORTAL_DENIED', 403);
    }
    if (getenv('UC029_IDENTITY_PORTAL_ENABLED') !== '1'
        || getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    }
    $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $root = is_string($configured) ? realpath($configured) : false;
    $portalRoot = realpath(dirname(__DIR__, 2));
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($root === false || $portalRoot === false || $documentRoot === false
        || !str_starts_with($root, '/') || $root === $portalRoot
        || str_starts_with($root, $portalRoot . '/')
        || $root === $documentRoot || str_starts_with($root, $documentRoot . '/')) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    }
    $layoutPath = is_file($root . '/app/PrismaWebLayout.php')
        ? $root . '/app/PrismaWebLayout.php' : $root . '/PrismaWebLayout.php';
    $resolvedLayout = realpath($layoutPath);
    if ($resolvedLayout === false || !is_readable($resolvedLayout)
        || $resolvedLayout === $documentRoot
        || str_starts_with($resolvedLayout, $documentRoot . '/')) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    }
    require_once $resolvedLayout;
    require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
    require_once PrismaWebLayout::path('inc/Uc029CreditIdentityHandoff.php');
    require_once dirname(__DIR__, 2) . '/inc/CampusPaymentSession.php';
    // This call reads the live Moodle auth session, never $_POST['username'].
    $principal = CampusPaymentSession::principal();
    if (!function_exists('confirm_sesskey')
        || !is_string($_POST['sesskey'] ?? null)
        || !confirm_sesskey($_POST['sesskey'])) {
        throw new RuntimeException('UC029_PORTAL_DENIED', 403);
    }
    $secret = getenv('UC029_PORTAL_WEB_HMAC_SECRET');
    if (!is_string($secret) || !function_exists('curl_init')) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    }
    $courseCode = $_POST['course_code'] ?? null; // Context hint, NOT entitlement.
    if (!is_string($courseCode)) {
        throw new RuntimeException('UC029_PORTAL_DENIED', 403);
    }
    $base = PrismaPayUrls::webBase();
    if ($base !== 'https://web-dev.prisma.cat') {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    }
    $request = Uc029CreditIdentityHandoff::issue(
        $principal, $courseCode, 'development', 'web-dev.prisma.cat', $secret
    );
    $headerLines = [];
    foreach ($request['headers'] as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    $curl = curl_init($base . Uc029CreditIdentityHandoff::PATH);
    if ($curl === false) throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    $reply = '';
    try {
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $request['body'],
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $part) use (&$reply): int {
                if (strlen($reply) + strlen($part) > 256) return 0;
                $reply .= $part; return strlen($part);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if (!curl_setopt_array($curl, $options)
            || curl_exec($curl) === false
            || (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
        }
    } finally { curl_close($curl); }
    $result = json_decode($reply, true);
    if (!is_array($result) || count($result) !== 2
        || ($result['ok'] ?? null) !== true
        || ($result['verified'] ?? null) !== true) {
        throw new RuntimeException('UC029_PORTAL_UNAVAILABLE', 503);
    }
    echo '{"ok":true,"identity_verified":true}';
} catch (Throwable $ignored) {
    $status = (int) $ignored->getCode();
    http_response_code(in_array($status, [401,403,405], true) ? $status : 503);
    echo '{"ok":false}';
}
