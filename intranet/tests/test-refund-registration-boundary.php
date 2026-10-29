<?php

declare(strict_types=1);

/** UC-028 pure contract/transport tests and session/ACL seams; no database/network. */
require_once dirname(__DIR__) . '/RefundRegistrationClient.php';
$passed = 0;
$failed = [];
$check = static function (bool $value, string $name) use (&$passed, &$failed): void {
    if ($value) ++$passed; else $failed[] = $name;
};
$reject = static function (callable $work, int $status, string $name) use ($check): void {
    try { $work(); $check(false, $name); }
    catch (Throwable $error) { $check($error->getCode() === $status, $name . ' (' . $error::class . ')'); }
};
$restore = [];
$env = static function (string $key, ?string $value) use (&$restore): void {
    if (!array_key_exists($key, $restore)) $restore[$key] = getenv($key);
    putenv($value === null ? $key : $key . '=' . $value);
};
$temporary = sys_get_temp_dir() . '/uc028-intranet-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
try {
    $preview = ['action' => 'preview_refund', 'evidence_id' => str_repeat('a', 64),
        'reason_code' => 'CANCELLATION', 'reason' => 'Retorn acordat a l’expedient.', 'decision_ref' => 'CAS:2026-17'];
    $confirm = ['action' => 'confirm_refund', 'case_id' => str_repeat('b', 64), 'preview_hash' => str_repeat('c', 64)];
    $check(RefundRegistrationClient::normalize($preview) === $preview, 'valid preview retains exact decision');
    $check(RefundRegistrationClient::normalize($confirm) === $confirm, 'confirmation contains only immutable case/hash');
    foreach (['refund_status', 'queue_refund_notice'] as $action) {
        $check(RefundRegistrationClient::normalize(['action' => $action, 'case_id' => str_repeat('b', 64)])['action'] === $action, $action);
    }
    foreach (['actor', 'roles', 'amount', 'beneficiary', 'signature', 'url', 'bank', 'reference', 'uuid_credit'] as $field) {
        $reject(static fn () => RefundRegistrationClient::normalize($preview + [$field => 'browser-value']), 422, 'reject browser ' . $field);
    }
    foreach ([[], ['action' => 'execute_refund'], array_diff_key($preview, ['decision_ref' => true]),
        array_replace($preview, ['evidence_id' => str_repeat('A', 64)]),
        array_replace($preview, ['reason_code' => 'bad code']),
        array_replace($preview, ['reason' => '']), array_replace($preview, ['reason' => "line\nbreak"]),
        array_replace($preview, ['reason' => str_repeat('é', 501)]),
        array_replace($preview, ['decision_ref' => 'https://private.example/document']),
        array_replace($preview, ['decision_ref' => '../private']),
        array_replace($confirm, ['preview_hash' => false])] as $invalid) {
        $reject(static fn () => RefundRegistrationClient::normalize($invalid), 422, 'invalid command rejected');
    }
    $env('SIF_ENV', 'development');
    $env('SIF_INTERNAL_REFUND_REGISTRATION_API_URL', null);
    $env('SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH', null);
    $env('SIF_INTERNAL_QUERY_API_URL', 'https://pay-dev.prisma.cat/api/factures/query.php');
    $env('SIF_INTERNAL_API_KEY_ID', 'uc028-synthetic-test-key');
    $secret = str_repeat('synthetic-only-', 4);
    $env('SIF_INTERNAL_API_SECRET', $secret);
    $calls = [];
    $client = new RefundRegistrationClient(static function ($url, $headers, $body) use (&$calls): array {
        $calls[] = [$url, $headers, $body];
        return [200, '{"ok":true,"state":"PREVIEWED"}'];
    });
    $response = $client->request('server-actor', ['accounting', 'ACCOUNTING'], $preview);
    $check($response['_http_status'] === 200 && count($calls) === 1, 'one authenticated command, no retry');
    [$url, $headers, $body] = $calls[0];
    $map = [];
    foreach ($headers as $header) { [$key, $value] = explode(': ', $header, 2); $map[$key] = $value; }
    $check($url === 'https://pay-dev.prisma.cat/api/payments/refund-registration.php', 'fixed canonical target');
    $check($map['X-SIF-Actor-Id'] === 'server-actor' && $map['X-SIF-Actor-Roles'] === 'ACCOUNTING', 'server identity and canonical roles');
    $check(hash_equals($map['X-SIF-Signature'], hash_hmac('sha256', implode("\n", [
        'POST', '/api/payments/refund-registration.php', $map['X-SIF-Timestamp'], $map['X-SIF-Request-Id'],
        'server-actor', 'ACCOUNTING', hash('sha256', $body),
    ]), $secret)), 'signature binds path, body and server actor');
    $check(!str_contains($body, $secret) && !str_contains($body, 'server-actor'), 'credentials absent from payload');
    $check(json_decode($body, true, 32, JSON_THROW_ON_ERROR) === $preview, 'exact preview body');
    $client->request('server-actor', ['ACCOUNTING'], $confirm);
    $client->request('server-actor', ['ACCOUNTING'], $confirm);
    $check($calls[1][2] === $calls[2][2], 'transport retries preserve original case and confirmation hash');
    $check($calls[1][1] !== $calls[2][1], 'transport request identity differs without changing business key');
    $before = count($calls);
    $reject(static fn () => $client->request("actor\r\nInjected: yes", ['ACCOUNTING'], $preview), 401, 'header injection actor');
    $reject(static fn () => $client->request('server-actor', ['ACCOUNTING,ADMIN'], $preview), 401, 'header injection role');
    $reject(static fn () => $client->request('server-actor', [], $preview), 401, 'missing roles');
    $check(count($calls) === $before, 'rejected identities never reach transport');
    foreach ([[302, '{"ok":true}'], [200, '<html>error</html>'], [200, '[]'], [200, str_repeat('x', 1048577)], [0, false]] as $bad) {
        $transport = new RefundRegistrationClient(static fn () => $bad);
        $reject(static fn () => $transport->request('server-actor', ['ACCOUNTING'], $preview), 502, 'fail closed on redirect/malformed transport');
    }
    foreach (['https://pay.prisma.cat/api/payments/refund-registration.php',
        'http://pay-dev.prisma.cat/api/payments/refund-registration.php',
        'https://pay-dev.prisma.cat/api/payments/refund-registration.php?redirect=elsewhere',
        'https://user:secret@pay-dev.prisma.cat/api/payments/refund-registration.php',
        'https://pay-dev.prisma.cat/api/credits/create.php'] as $badUrl) {
        $env('SIF_INTERNAL_REFUND_REGISTRATION_API_URL', $badUrl);
        $reject(static fn () => new RefundRegistrationClient(), 503, 'invalid URL boundary');
    }
    $env('SIF_INTERNAL_REFUND_REGISTRATION_API_URL', null);
    $env('SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH', '/api/credits/create.php');
    $reject(static fn () => new RefundRegistrationClient(), 503, 'signed path cannot be overridden');
    $env('SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH', null);

    // The actual access class runs against an explicit session/ACL seam. The
    // real main same-origin and CSRF helpers are used byte-for-byte; no DB opens.
    copy(dirname(__DIR__) . '/RefundRegistrationAccess.php', $temporary . '/RefundRegistrationAccess.php');
    copy(dirname(__DIR__) . '/IntranetMutationCsrf.php', $temporary . '/IntranetMutationCsrf.php');
    $originSource = var_export(dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php', true);
    file_put_contents($temporary . '/InvoiceFiscalCaseAccess.php', '<?php require_once ' . $originSource . ';'
        . 'final class InvoiceTreatmentReviewRuntime { public static function authorize(bool $ajax): array {'
        . 'if ($ajax) LegacyInvoiceMutationAuthorization::assertSameOrigin();'
        . 'if (($_SESSION["authenticated"]??false)!==true) throw new RuntimeException("Session",401);'
        . 'return ["server-actor",$_SESSION["server_roles"]??[]]; }}'
        . 'final class InvoiceFiscalCaseAccess { public static function assertCanEdit(array $identity): void {'
        . 'if (!in_array("ACCOUNTING",$identity[1],true)) throw new RuntimeException("ACL",403); }}');
    require $temporary . '/RefundRegistrationAccess.php';
    $env('SIF_REFUND_REGISTRATION_UI_ENABLED', null);
    $reject(static fn () => RefundRegistrationAccess::authorize(false), 503, 'UI disabled by default');
    $check(!class_exists('InvoiceTreatmentReviewRuntime', false), 'disabled channel does not load identity');
    $env('SIF_REFUND_REGISTRATION_UI_ENABLED', '1');
    $_SERVER = ['REQUEST_METHOD' => 'GET'];
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 405, 'AJAX requires POST before identity');
    session_id('uc028' . bin2hex(random_bytes(8)));
    session_start(['use_cookies' => 0, 'cache_limiter' => '', 'save_path' => $temporary]);
    $_SESSION = ['authenticated' => true, 'server_roles' => ['ACCOUNTING']];
    $check(RefundRegistrationAccess::authorize(false) === ['server-actor', ['ACCOUNTING']], 'authorized GET refreshes server identity');
    $env('INTRANET_ALLOWED_ORIGINS', 'https://intranet.example.test');
    $_SERVER = ['REQUEST_METHOD' => 'POST', 'HTTP_ORIGIN' => 'https://intranet.example.test',
        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    $token = IntranetMutationCsrf::token(RefundRegistrationAccess::CSRF_SCOPE);
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
    $_POST = ['actor' => 'browser-admin', 'roles' => ['ADMIN']];
    $check(RefundRegistrationAccess::authorize(true) === ['server-actor', ['ACCOUNTING']], 'body cannot replace authenticated identity');
    $_SESSION['authenticated'] = false;
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 401, 'unauthenticated request denied');
    $_SESSION['authenticated'] = true;
    $_SESSION['server_roles'] = ['READER'];
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 403, 'read permission does not authorize refund');
    $_SESSION['server_roles'] = ['ACCOUNTING'];
    $_SERVER['HTTP_ORIGIN'] = 'https://foreign.example.test';
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 403, 'cross-origin POST denied');
    unset($_SERVER['HTTP_ORIGIN']);
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 403, 'missing origin signals denied');
    $_SERVER['HTTP_ORIGIN'] = 'https://intranet.example.test';
    $_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('d', 64);
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 403, 'foreign CSRF denied');
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
    $_SESSION['_sif_intranet_mutation_csrf'][RefundRegistrationAccess::CSRF_SCOPE]['created_at'] = time() - 7201;
    $reject(static fn () => RefundRegistrationAccess::authorize(true), 403, 'expired CSRF denied');
    $error = RefundRegistrationAccess::error(new RuntimeException('private secret details', 500));
    $check($error[0] === 503 && !str_contains($error[1]['error'], 'private secret'), 'opaque errors never leak upstream/private detail');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION = []; session_destroy(); }
    foreach ($restore as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    foreach (glob($temporary . '/*') ?: [] as $file) unlink($file);
    rmdir($temporary);
}
foreach ($failed as $failure) fwrite(STDERR, 'FAIL ' . $failure . "\n");
echo 'UC028 intranet boundary: ' . $passed . ' PASS / ' . count($failed) . " FAIL\n";
exit($failed === [] ? 0 : 1);
