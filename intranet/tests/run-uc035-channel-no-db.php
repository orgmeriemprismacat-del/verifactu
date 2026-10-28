<?php

declare(strict_types=1);

// Real gate, URL client constructor and purpose-scoped CSRF; no SQL/HTTP/SIF.
$root = dirname(__DIR__);
require_once $root . '/SifFiscalAuditRuntimeGate.php';
require_once $root . '/SifFiscalAuditClient.php';
require_once $root . '/IntranetMutationCsrf.php';
$saved = [];
foreach (['SIF_UC035_READ_ENABLED', 'SIF_ENV', 'SIF_INTERNAL_API_ALLOW_HTTP', 'SIF_INTERNAL_FISCAL_AUDIT_URL'] as $name) $saved[$name] = getenv($name);
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException($message);
    ++$passed;
};
$reject = static function (callable $call, ?int $code, string $message) use ($check): void {
    try { $call(); } catch (Throwable $error) {
        $check($code === null || $error->getCode() === $code, $message . ': wrong rejection');
        return;
    }
    throw new RuntimeException($message . ': unexpectedly accepted');
};
$sessionDirectory = sys_get_temp_dir() . '/uc035-session-' . bin2hex(random_bytes(6));
if (!mkdir($sessionDirectory, 0700)) throw new RuntimeException('Cannot prepare isolated session fixture');
try {
    putenv('SIF_ENV=development');
    foreach ([null, '', '0', 'true', 'yes', '1 '] as $flag) {
        $flag === null ? putenv('SIF_UC035_READ_ENABLED') : putenv('SIF_UC035_READ_ENABLED=' . $flag);
        $reject(static fn () => SifFiscalAuditRuntimeGate::assertEnabled(), 503, 'Disabled or ambiguous flag');
    }
    putenv('SIF_UC035_READ_ENABLED=1');
    foreach (['dev', 'development', 'test'] as $environment) {
        putenv('SIF_ENV=' . $environment);
        $check(SifFiscalAuditRuntimeGate::isEnabled(), 'Allowed inert channel environment');
    }
    foreach (['', 'pre', 'preproduction', 'prod', 'production', 'TEST', 'unknown'] as $environment) {
        putenv('SIF_ENV=' . $environment);
        $reject(static fn () => SifFiscalAuditRuntimeGate::assertEnabled(), 503, 'Environment must remain blocked');
    }
    $server = ['HTTP_HOST' => 'intranet-dev.prisma.cat', 'HTTPS' => 'on', 'HTTP_ORIGIN' => 'https://intranet-dev.prisma.cat'];
    SifFiscalAuditRuntimeGate::assertSameOrigin($server); ++$passed;
    SifFiscalAuditRuntimeGate::assertSameOrigin(array_replace($server, ['HTTP_ORIGIN' => 'https://INTRANET-DEV.PRISMA.CAT:443'])); ++$passed;
    SifFiscalAuditRuntimeGate::assertSameOrigin(['HTTP_HOST' => '127.0.0.1:8123', 'HTTP_ORIGIN' => 'http://127.0.0.1:8123']); ++$passed;
    foreach ([null, 'null', 'https://other.invalid', 'http://intranet-dev.prisma.cat', 'https://intranet-dev.prisma.cat:444',
        'https://user@intranet-dev.prisma.cat', 'https://intranet-dev.prisma.cat/path', 'https://intranet-dev.prisma.cat?q=x',
        'https://intranet-dev.prisma.cat#x'] as $origin) {
        $request = array_replace($server, ['HTTP_ORIGIN' => $origin]);
        $reject(static fn () => SifFiscalAuditRuntimeGate::assertSameOrigin($request), 403, 'Cross-origin or malformed origin');
    }
    $reject(static fn () => SifFiscalAuditRuntimeGate::assertSameOrigin(array_replace($server, ['HTTP_HOST' => "intranet-dev.prisma.cat\r\nInjected: x"])), 403, 'Invalid request host');

    $uuid = 'a1111111-b222-4333-8444-e55555555555';
    $check(SifFiscalAuditClient::normalizeUuid(strtoupper($uuid)) === $uuid, 'UUID canonicalization');
    foreach (['', 'invalid', ' ' . $uuid, $uuid . ' ', '{' . $uuid . '}',
        'a1111111-b222-c333-d444-e55555555555', 'a1111111-b222-0333-8444-e55555555555', 1, [], null] as $value) {
        $reject(static fn () => SifFiscalAuditClient::normalizeUuid($value), 422, 'Malformed invoice UUID');
    }
    putenv('SIF_ENV=development'); putenv('SIF_INTERNAL_API_ALLOW_HTTP=0');
    $new = static fn (string $url) => new SifFiscalAuditClient($url, 'synthetic-key', str_repeat('k', 32));
    $new('https://pay-dev.prisma.cat/api/fiscal-records/query.php'); ++$passed;
    foreach (['https://pay.prisma.cat/api/fiscal-records/query.php', 'https://pay-dev.prisma.cat/api/aeat/operations.php',
        'https://pay-dev.prisma.cat/api/fiscal-records/query.php?action=reconcile',
        'https://user:secret@pay-dev.prisma.cat/api/fiscal-records/query.php',
        'https://pay-dev.prisma.cat:8443/api/fiscal-records/query.php',
        'http://pay-dev.prisma.cat/api/fiscal-records/query.php'] as $url) {
        $reject(static fn () => $new($url), null, 'Fixed read-only SIF target');
    }
    $reject(static fn () => new SifFiscalAuditClient('https://pay-dev.prisma.cat/api/fiscal-records/query.php', 'synthetic-key', 'short'), null, 'Weak secret');
    putenv('SIF_ENV=test'); putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
    $new('http://127.0.0.1:8123/api/fiscal-records/query.php'); ++$passed;
    putenv('SIF_UC035_READ_ENABLED=0');
    $reject(static fn () => $new('http://127.0.0.1:8123/api/fiscal-records/query.php'), 503, 'Client has independent default-off boundary');

    ini_set('session.save_path', $sessionDirectory);
    ini_set('session.use_cookies', '0');
    session_id('uc035' . bin2hex(random_bytes(8)));
    if (!session_start()) throw new RuntimeException('Cannot start isolated CSRF session');
    $scope = SifFiscalAuditRuntimeGate::CSRF_SCOPE;
    $token = IntranetMutationCsrf::token($scope);
    $check((bool) preg_match('/^[a-f0-9]{64}$/D', $token), 'Session-bound query token');
    $check(IntranetMutationCsrf::token($scope) === $token, 'Token survives repeated page access');
    $otherToken = IntranetMutationCsrf::token('uc035_other_scope');
    $check(!hash_equals($otherToken, $token), 'Different purpose has a different token');
    IntranetMutationCsrf::assertValid($scope, ['REQUEST_METHOD' => 'POST', 'HTTP_X_CSRF_TOKEN' => $token]); ++$passed;
    foreach ([null, '', $otherToken, str_repeat('a', 64)] as $candidate) {
        $reject(static fn () => IntranetMutationCsrf::assertValid($scope, ['REQUEST_METHOD' => 'POST', 'HTTP_X_CSRF_TOKEN' => $candidate]), 403, 'Missing, invalid or wrong-purpose token');
    }
    $reject(static fn () => IntranetMutationCsrf::assertValid($scope, ['REQUEST_METHOD' => 'GET', 'HTTP_X_CSRF_TOKEN' => $token]), 405, 'CSRF validation requires POST');
    $_SESSION['_sif_intranet_mutation_csrf'][$scope]['created_at'] = time() - 7201;
    $reject(static fn () => IntranetMutationCsrf::assertValid($scope, ['REQUEST_METHOD' => 'POST', 'HTTP_X_CSRF_TOKEN' => $token]), 403, 'Expired query token');
    session_destroy();
    $reject(static fn () => IntranetMutationCsrf::token($scope), 401, 'Token requires a live session');
    echo "UC-035 channel boundaries: {$passed} PASS / 0 FAIL; no SQL, HTTP or external service\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    foreach ($saved as $name => $value) $value === false ? putenv($name) : putenv($name . '=' . $value);
    foreach (glob($sessionDirectory . '/sess_*') ?: [] as $file) unlink($file);
    rmdir($sessionDirectory);
}
