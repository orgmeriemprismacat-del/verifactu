<?php
declare(strict_types=1);

/** Executes the additive boundary with explicit session/menu doubles; no DB. */
require dirname(__DIR__) . '/Uc030RejectedHeadAccess.php';
final class InvoiceTreatmentReviewRuntime
{
    public static array $calls = [];
    public static array $identity = ['session-actor', ['REVIEWER']];
    public static function authorize(bool $ajax): array { self::$calls[] = $ajax; return self::$identity; }
}
final class InvoiceFiscalCaseAccess
{
    public static int $calls = 0;
    public static bool $allowed = true;
    public static function assertCanEdit(array $identity): void {
        ++self::$calls;
        if (!self::$allowed) throw new RuntimeException('Menu denied', 403);
    }
}
final class IntranetMutationCsrf
{
    public static array $scopes = [];
    public static bool $allowed = true;
    public static function token(string $scope): string { self::$scopes[] = $scope; return str_repeat('a', 64); }
    public static function assertValid(string $scope, array $server): void {
        self::$scopes[] = $scope;
        if (!self::$allowed) throw new RuntimeException('CSRF denied', 403);
    }
}
final class Uc030RejectedHeadClient { public static int $calls = 0; public function __construct() { ++self::$calls; } }
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $call, int $code, string $label) use ($check): void {
    try { $call(); } catch (Throwable $error) { $check($error->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
putenv('SIF_UC030_HEAD_REVIEW_UI_ENABLED'); putenv('SIF_UC030_HEAD_REVIEW_ROLES');
$reject(fn () => Uc030RejectedHeadAccess::authorize(false), 503, 'default UI gate denies');
$check(InvoiceTreatmentReviewRuntime::$calls === [] && InvoiceFiscalCaseAccess::$calls === 0
    && Uc030RejectedHeadClient::$calls === 0, 'OFF precedes session, menu DB and transport');
putenv('SIF_UC030_HEAD_REVIEW_UI_ENABLED=1');
$reject(fn () => Uc030RejectedHeadAccess::authorize(true), 503, 'empty role allowlist denies before session');
putenv('SIF_UC030_HEAD_REVIEW_ROLES=REVIEWER,');
$reject(fn () => Uc030RejectedHeadAccess::authorize(true), 503, 'malformed role allowlist denies');
foreach (['INVALID ROLE', 'INVALID/ROLE'] as $role) {
    putenv('SIF_UC030_HEAD_REVIEW_ROLES=' . $role);
    $reject(fn () => Uc030RejectedHeadAccess::authorize(false), 503, 'role configuration matches SIF shape: ' . $role);
}
$check(InvoiceTreatmentReviewRuntime::$calls === [], 'invalid configuration never opens shared runtime');
putenv('SIF_UC030_HEAD_REVIEW_ROLES=reviewer, SECOND');
$identity = Uc030RejectedHeadAccess::authorize(false);
$check($identity === ['session-actor', ['REVIEWER'], str_repeat('a', 64)]
    && InvoiceTreatmentReviewRuntime::$calls === [false], 'page reuses authenticated read context');
$check(IntranetMutationCsrf::$scopes === ['uc030_head_review'], 'page token is UC030 purpose scoped');
$identity = Uc030RejectedHeadAccess::authorize(true);
$check($identity === ['session-actor', ['REVIEWER'], ''] && InvoiceTreatmentReviewRuntime::$calls === [false, true],
    'AJAX refreshes session through same-origin runtime');
$check(InvoiceFiscalCaseAccess::$calls === 2 && Uc030RejectedHeadClient::$calls === 2,
    'read permission never substitutes for edit or target validation');
InvoiceTreatmentReviewRuntime::$identity = ['session-actor', ['OTHER']];
$reject(fn () => Uc030RejectedHeadAccess::authorize(true), 403, 'unconfigured role denied');
$check(InvoiceFiscalCaseAccess::$calls === 2, 'unconfigured reviewer cannot reach menu edit boundary');
InvoiceTreatmentReviewRuntime::$identity = ['session-actor', ['REVIEWER']];
InvoiceFiscalCaseAccess::$allowed = false;
$reject(fn () => Uc030RejectedHeadAccess::authorize(true), 403, 'review role cannot bypass invoice edit policy');
InvoiceFiscalCaseAccess::$allowed = true; IntranetMutationCsrf::$allowed = false;
$reject(fn () => Uc030RejectedHeadAccess::authorize(true), 403, 'review role cannot bypass CSRF');
IntranetMutationCsrf::$allowed = true;
$reject(fn () => Uc030RejectedHeadAccess::assertReviewRole(['actor', ['REVIEWER' . "\r\nInjected"]]), 401,
    'malformed session roles rejected');

$normalize = static fn (array $request): array => Uc030RejectedHeadAccess::normalize((object) $request);
$check($normalize(['action' => 'discover']) === ['action' => 'discover'], 'discovery derives identifiers at SIF');
$reject(fn () => $normalize(['action' => 'discover', 'head_queue_id' => 10]), 422,
    'discovery cannot select a browser-provided head');
$reject(fn () => $normalize(['action' => 'discover', 'expected_fingerprint' => str_repeat('a', 64)]), 422,
    'discovery accepts no additional override');
$preview = ['action' => 'preview', 'head_queue_id' => 10, 'successor_queue_id' => 12,
    'attempt_uuid' => 'AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA'];
$check($normalize($preview)['attempt_uuid'] === strtolower($preview['attempt_uuid']), 'attempt identity normalized without remote lookup');
$check($normalize(['action' => 'status', 'head_queue_id' => 10]) === ['action' => 'status', 'head_queue_id' => 10],
    'head-only readback supports another browser');
$confirm = array_merge($preview, ['action' => 'confirm', 'command_id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    'expected_fingerprint' => str_repeat('c', 64), 'reason' => '  Synthetic reviewed continuation  ', 'confirmed' => true]);
$check($normalize($confirm)['reason'] === 'Synthetic reviewed continuation', 'confirmation preserves semantic identity and trims reason');
foreach (['actor_id' => 'forged', 'roles' => ['ADMIN'], 'url' => 'https://example.invalid/', 'proof' => []] as $key => $value) {
    $reject(fn () => $normalize($preview + [$key => $value]), 422, 'browser cannot inject ' . $key);
}
foreach (['10', 10.0, 0, -1, true] as $id) {
    $bad = $preview; $bad['head_queue_id'] = $id;
    $reject(fn () => $normalize($bad), 422, 'nonpositive/noninteger queue ID denied ' . get_debug_type($id));
}
$bad = $preview; $bad['successor_queue_id'] = 10;
$reject(fn () => $normalize($bad), 422, 'successor must follow predecessor');
foreach (['confirmed' => 1, 'expected_fingerprint' => str_repeat('C', 64), 'reason' => 'short',
    'command_id' => 'bbbbbbbb-bbbb-1bbb-8bbb-bbbbbbbbbbbb'] as $key => $value) {
    $bad = $confirm; $bad[$key] = $value;
    $reject(fn () => $normalize($bad), 422, 'invalid confirmation field rejected: ' . $key);
}
$bad = $confirm; $bad['reason'] = "synthetic\0reason with control";
$reject(fn () => $normalize($bad), 422, 'control bytes forbidden in review reason');
$reject(fn () => $normalize(['action' => 'status', 'head_queue_id' => 10, 'command_id' => null]), 422,
    'null command identity does not silently become head-only query');
[$status, $error] = Uc030RejectedHeadAccess::error(new RuntimeException('secret synthetic path /private', 500));
$check($status === 503 && !str_contains($error['error'], 'private'), 'errors are redacted before channel response');

// Include the actual entry points in isolated PHP processes without any shared
// runtime doubles. OFF must return before loading session/DB dependencies.
foreach (['uc030-revisio-capcal.php' => 'GET', 'ajax/alumnes/uc030-revisio-capcal.php' => 'POST'] as $file => $method) {
    $path = dirname(__DIR__) . '/' . $file;
    $code = 'putenv("SIF_UC030_HEAD_REVIEW_UI_ENABLED"); $_GET=[]; $_SERVER["REQUEST_METHOD"]='
        . var_export($method, true) . '; ob_start(); include ' . var_export($path, true)
        . '; $body=ob_get_clean(); echo json_encode([http_response_code(), class_exists("InvoiceTreatmentReviewRuntime",false), $body]);';
    $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start isolated entry-point check');
    $output = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
    $decoded = json_decode($output, true);
    $check($exit === 0 && $stderr === '' && is_array($decoded) && $decoded[0] === 503 && $decoded[1] === false,
        'actual ' . $file . ' OFF before loading shared session/DB bootstrap');
}
echo "UC030 access/input: {$passed} PASS / 0 FAIL (boundary doubles and isolated inactive entry points)\n";
