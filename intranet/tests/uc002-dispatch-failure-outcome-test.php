<?php
declare(strict_types=1);

/**
 * UC-002 focused post-dispatch failure test. No SIF, HTTP or SQL connection.
 * The staged endpoint remains 503 and is inspected, never executed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002PaymentFailureOutcome.php';

$passed = $failed = 0;
function checkFailure(string $label, callable $check): void {
    global $passed, $failed;
    try { $check(); ++$passed; echo "PASS $label\n"; }
    catch (Throwable $error) { ++$failed; echo "FAIL $label: {$error->getMessage()}\n"; }
}
function assertFailure(bool $yes): void {
    if (!$yes) throw new RuntimeException('Unexpected controller failure outcome');
}

foreach ([400, 401, 403, 409, 415, 422, 503, 0] as $code) {
    checkFailure('predispatch failure ' . $code . ' has definite nonmutation', static function () use ($code): void {
        $out = Uc002PaymentFailureOutcome::fromThrowable(
            new RuntimeException('typed preflight refusal', $code), false
        );
        assertFailure($out['_http_status'] === ($code === 0 ? 500 : $code)
            && $out['ok'] === false && $out['command_confirmed'] === false
            && $out['mutation_performed'] === false && $out['recovery_required'] === false
            && !isset($out['resolution']));
    });
}
foreach ([0, 400, 401, 403, 409, 422, 500, 502, 503, 504] as $code) {
    checkFailure('postdispatch failure ' . $code . ' is always ambiguous', static function () use ($code): void {
        $out = Uc002PaymentFailureOutcome::fromThrowable(
            new RuntimeException('private receipt/key/transport detail', $code), true
        );
        assertFailure($out['_http_status'] === 502
            && $out['ok'] === false && $out['command_confirmed'] === false
            && $out['mutation_performed'] === null && $out['recovery_required'] === true
            && $out['resolution'] === 'PAYMENT_RESULT_UNCONFIRMED'
            && !str_contains(json_encode($out), 'private receipt/key/transport detail')
            && str_contains($out['error'], 'comanda originals'));
    });
}
checkFailure('predispatch 503 carries only the verified local no-mutation marker', static function (): void {
    $result = Uc002PaymentFailureOutcome::fromThrowable(
        new RuntimeException('UC-023 connector absent', 503), false
    );
    assertFailure($result['_http_status'] === 503
        && $result['ok'] === false && $result['mutation_performed'] === false
        && $result['recovery_required'] === false
        && $result['status'] === 'UNAVAILABLE'
        && $result['boundary'] === 'UC002_PRE_DISPATCH_503');
});
checkFailure('postdispatch 503 cannot carry a no-mutation release marker', static function (): void {
    $result = Uc002PaymentFailureOutcome::fromThrowable(
        new RuntimeException('SIF timeout after dispatch', 503), true
    );
    assertFailure($result['_http_status'] === 502 && $result['mutation_performed'] === null
        && $result['recovery_required'] === true
        && !array_key_exists('status', $result)
        && !array_key_exists('boundary', $result));
});
checkFailure('predispatch 500 has no special 503 release marker', static function (): void {
    $result = Uc002PaymentFailureOutcome::fromThrowable(
        new RuntimeException('preflight failed', 500), false
    );
    assertFailure($result['_http_status'] === 500
        && !array_key_exists('status', $result)
        && !array_key_exists('boundary', $result));
});
checkFailure('predispatch 500 does not leak infrastructure exception', static function (): void {
    $out = Uc002PaymentFailureOutcome::fromThrowable(
        new RuntimeException('mysql://secret@server', 500), false
    );
    assertFailure(!str_contains(json_encode($out), 'mysql://secret@server'));
});
checkFailure('staged controller 503 before session and SIF', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/efectuarPagament.php');
    $gate = strpos($source, 'http_response_code(503);');
    $return = strpos($source, 'return;', $gate);
    $boot = strpos($source, "require_once \$root . '/Uc002PaymentAccess.php';");
    assertFailure($gate !== false && $return > $gate && $boot > $return);
});
checkFailure('both issue-and-pay and register/credit have dispatch fence before command', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/efectuarPagament.php');
    assertFailure(str_contains($source, "\$dispatchStarted = false;")
        && substr_count($source, '$dispatchStarted = true;') === 2
        && substr_count($source, 'SifPaymentCommandResult::execute(') === 2
        && strpos($source, '$dispatchStarted = true;') < strpos($source, 'SifPaymentCommandResult::execute(')
        && str_contains($source, 'Uc002PaymentFailureOutcome::fromThrowable($exception, $dispatchStarted)')
        && !str_contains($source, "'mutation_performed' => false,\n        'error' =>"));
});
checkFailure('postdispatch failure keeps original idempotency and cannot dispatch', static function (): void {
    $error = Uc002PaymentFailureOutcome::fromThrowable(new RuntimeException('timeout', 502), true);
    assertFailure(!array_key_exists('idempotency_key', $error)
        && !array_key_exists('command_id', $error)
        && !array_key_exists('uuid_payment', $error)
        && $error['recovery_required'] === true);
});
checkFailure('predispatch 422 includes typed local no-mutation boundary', static function (): void {
    $reply = Uc002PaymentFailureOutcome::fromThrowable(
        new InvalidArgumentException('invalid amount', 422), false
    );
    assertFailure(($reply['_http_status'] ?? null) === 422
        && ($reply['boundary'] ?? null) === 'UC002_PRE_DISPATCH_NO_MUTATION'
        && ($reply['mutation_performed'] ?? null) === false
        && ($reply['command_confirmed'] ?? null) === false
        && ($reply['recovery_required'] ?? null) === false);
});
checkFailure('pre-dispatch 500 has no local retry marker', static function (): void {
    $reply = Uc002PaymentFailureOutcome::fromThrowable(
        new RuntimeException('server failure', 500), false
    );
    assertFailure(!array_key_exists('boundary', $reply));
});
checkFailure('controller 200 read-only decision has complete no-write envelope', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/efectuarPagament.php');
    $start = strpos($source, "if ((\$decision['mutation_allowed'] ?? false) !== true)");
    $end = $start === false ? false : strpos($source, 'return;', $start);
    assertFailure($start !== false && $end !== false);
    $branch = substr($source, $start, $end - $start);
    assertFailure(str_contains($branch, "'boundary' => 'UC002_READONLY_DECISION'")
        && str_contains($branch, "'command_confirmed' => false")
        && str_contains($branch, "'mutation_performed' => false")
        && str_contains($branch, "'recovery_required' => false"));
});
printf("UC002 controller failure after dispatch: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed > 0 ? 0 : 1);
