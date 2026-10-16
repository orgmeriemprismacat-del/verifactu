<?php
declare(strict_types=1);

/**
 * UC-015/016 SEC-015-02 synthetic PAY browser cutover regression.
 * Run: php web/tests/uc015_grouped_gp2_browser_cutover_test.php
 * No database, HTTP, SMTP, payment, flags on hosting or real credentials.
 */
$web = dirname(__DIR__);
$root = dirname($web);
require_once $web . '/inc/GroupedPaymentAccessToken.php';
require_once $web . '/inc/GroupedPaymentTokenPolicy.php';
require_once $web . '/inc/GroupedPaymentLegacyCompatibility.php';
require_once $web . '/inc/LegacyPaymentToken.php';
require_once $root . '/sif/src/Http/PayBrowserPrivacy.php';
require_once $root . '/sif/src/Http/PayWebRouter.php';

$passes = 0;
$check = static function (bool $value, string $name) use (&$passes): void {
    if (!$value) throw new RuntimeException('FAIL: ' . $name);
    ++$passes;
};
$reject = static function (callable $action): bool {
    try { $action(); } catch (Throwable) { return true; }
    return false;
};
$read = static function (string $path): string {
    $source = file_get_contents($path);
    if (!is_string($source)) throw new RuntimeException('Unreadable fixture: ' . $path);
    return $source;
};
$keys = [
    'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
    'SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS',
    'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT',
    'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL',
    'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST',
];
$original = [];
foreach ($keys as $key) { $original[$key] = getenv($key); putenv($key); }

try {
    $now = new DateTimeImmutable('2026-10-16T10:00:00Z');
    $secret = str_repeat('synthetic-only-uc015-', 2);
    $expiry = $now->modify('+600 seconds');
    $token = GroupedPaymentAccessToken::encode(9527, $secret, $expiry, $now);
    $check(str_starts_with($token, 'gp2.'), 'gp2 prefix');
    $check(GroupedPaymentAccessToken::decode($token, $secret, $now) === 9527, 'gp2 roundtrip');
    $check($reject(fn () => GroupedPaymentAccessToken::decode($token, $secret, $expiry)), 'gp2 expiry');
    $check($reject(fn () => GroupedPaymentAccessToken::decode($token, str_repeat('other-', 9), $now)), 'gp2 wrong secret');
    $raw = base64_decode(strtr(substr($token, 4), '-_', '+/'), true);
    $check(is_string($raw), 'gp2 bytes');
    $raw[1] = chr(ord($raw[1]) ^ 1);
    $modified = 'gp2.' . rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $check($reject(fn () => GroupedPaymentAccessToken::decode($modified, $secret, $now)), 'gp2 IV integrity');
    $check(!GroupedPaymentTokenPolicy::cutoverEnabled(), 'opt-in defaults OFF');
    $check($reject(fn () => GroupedPaymentTokenPolicy::expiryFromEnvironment($now)), 'missing TTL fails closed');
    putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=600');
    putenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1');
    $check(GroupedPaymentTokenPolicy::cutoverEnabled(), 'explicit cutover');
    $check(GroupedPaymentTokenPolicy::expiryFromEnvironment($now)->getTimestamp() === $expiry->getTimestamp(), 'configured TTL');

    $iv = str_repeat(chr(1), 16);
    $ciphertext = openssl_encrypt('9527', 'AES-128-CBC', $secret, OPENSSL_RAW_DATA, $iv);
    $check(is_string($ciphertext), 'V1 fixture encryption');
    $legacy = base64_encode($iv . hash_hmac('sha256', (string) $ciphertext, $secret, true) . $ciphertext);
    $check(LegacyPaymentToken::decode($legacy, $secret) === 9527, 'V1 historical decoder preserved');
    $check(!GroupedPaymentLegacyCompatibility::isTokenAllowed($legacy, $now), 'V1 denied without allowlist');
    putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=1');
    putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=2026-10-16');
    putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST=' . hash('sha256', $legacy));
    $check(GroupedPaymentLegacyCompatibility::isTokenAllowed($legacy, $now), 'V1 explicit drainage');
    $check(!GroupedPaymentLegacyCompatibility::isTokenAllowed($legacy, $now->modify('+1 day')), 'V1 hard cutoff');
    $check(!GroupedPaymentLegacyCompatibility::isTokenAllowed($legacy . 'x', $now), 'V1 exact token allowlist');

    $link = '/pagaments/#' . $token;
    $check(parse_url($link, PHP_URL_PATH) === '/pagaments/', 'fragment not in HTTP path');
    $check(parse_url($link, PHP_URL_FRAGMENT) === $token, 'opaque token only in fragment');
    $legacyLink = '/pagaments/#' . $legacy;
    $check(parse_url($legacyLink, PHP_URL_PATH) === '/pagaments/', 'new V1 bearer never in HTTP path');
    $check(parse_url($legacyLink, PHP_URL_FRAGMENT) === $legacy, 'V1 fragment preserved unchanged');

    $packProducer = $read($web . '/ajax/enviarInscripcioPack.php');
    $groupProducer = $read($web . '/DescompteGrup.php');
    foreach (['PACK' => $packProducer, 'GRUP' => $groupProducer] as $kind => $source) {
        $check(str_contains($source, 'GroupedPaymentTokenPolicy::cutoverEnabled()'), $kind . ' cutover gate');
        $check(str_contains($source, 'GroupedPaymentAccessToken::encode('), $kind . ' gp2 producer');
        $check(str_contains($source, "PrismaPayUrls::url('/pagaments/') . '#' ."), $kind . ' all new links use fragment');
        $check(!str_contains($source, "GroupedPaymentAccessToken::PREFIX) ? '#' : ''"), $kind . ' no raw V1 path for new link');
        $check(str_contains($source, "base64_encode("), $kind . ' historical producer retained');
    }
    // GRUP uses the same IDPAG for two DIFFERENT credentials. gp2 may
    // replace only its payment email link, not the V1 confirmation/journal.
    $check(str_contains($groupProducer, '$paymentToken = $hashIdPag;'), 'GRUP PAY link independent');
    $check(str_contains($groupProducer, 'return $hashIdPag;'), 'GRUP confirmation token preserved');
    $check(str_contains($groupProducer, '$idPag, $hashIdPag'), 'GRUP enrollment journal identity preserved');
    $consumer = $read($web . '/ajax/mostrar_pagina_pagament_grup_automatic.php');
    $check(str_contains($consumer, 'PayBrowserAccess::token('), 'cookie-scoped PAY access');
    $check(str_contains($consumer, 'GroupedPaymentAccessToken::decode('), 'authenticated gp2 consumer');
    $check(str_contains($consumer, 'GroupedPaymentLegacyCompatibility::isTokenAllowed('), 'V1 allowlist after cutover');
    $check(str_contains($consumer, 'LegacyPaymentToken::decode('), 'V1 controlled drain');

    // Existing synchronous PAY privacy script owns gp2 fragment exchange.
    $page = $read($web . '/pagina_pagament_grup_automatic.php');
    $privacy = $read($web . '/js1619773569/pay-browser-privacy.js');
    $check(str_contains($page, 'pay-browser-privacy.js?ver=1'), 'canonical privacy loader');
    $check(strpos($page, 'pay-browser-privacy.js') < strpos($page, 'mostrarPagamentGrupAutomatic.min.js'), 'privacy before checkout script');
    $check(!str_contains($page, 'window.prismaGroupedTokenExchange'), 'no competing inline exchange');
    $check(str_contains($privacy, 'var fragment = window.location.hash;'), 'fragment transport');
    $check(str_contains($privacy, 'window.history.replaceState('), 'URL cleanup');
    $check(str_contains($privacy, 'form.submit();'), 'immediate PAY POST');
    $check(str_contains($privacy, "input.name = 'accessToken'"), 'existing scoped cookie exchange');
    $check(!str_contains($privacy, '?accessToken='), 'no bearer in query');
    $router = new \Prisma\Sif\Http\PayWebRouter(require $root . '/sif/config/pay-web-routes.php');
    $check(($router->resolve('/pagaments/', 'POST')['status'] ?? null) === 200, 'PAY same-origin POST route');
    $check(\Prisma\Sif\Http\PayBrowserPrivacy::TOKEN_ROUTES['pagaments'] ===
        'mostrar_pagina_pagament_grup_automatic.php', 'PAY exchange endpoint');

    $deps = json_decode($read($root . '/sif/config/pay-web-dependencies.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach (['GroupedPaymentAccessToken.php', 'GroupedPaymentLegacyCompatibility.php',
              'GroupedPaymentTokenPolicy.php'] as $name) {
        $check(in_array('inc/' . $name, $deps, true), 'PAY dependency ' . $name);
    }
    echo "UC015 GP2 browser cutover: {$passes} PASS / 0 FAIL (synthetic PHP + source wiring; no E2E)\n";
} finally {
    foreach ($original as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
