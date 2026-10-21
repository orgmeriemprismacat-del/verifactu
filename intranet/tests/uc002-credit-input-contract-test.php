<?php
declare(strict_types=1);

/** Pure adapter contract; no SIF dispatch, PDO, credit mutation or session. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002CreditApplicationInput.php';

$passed = $failed = 0;
function creditCheck(string $name, callable $run): void {
    global $passed, $failed;
    try { $run(); ++$passed; echo "PASS $name\n"; }
    catch (Throwable $error) { ++$failed; echo "FAIL $name: {$error->getMessage()}\n"; }
}
function creditReject(callable $run): void {
    try { $run(); } catch (InvalidArgumentException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Invalid credit command was accepted');
}
$command = '11111111-1111-4111-8111-111111111111';
$input = ['movement_date' => '2026-10-21', 'notes' => '  Compensació legítima  '];
$expected = [
    'idempotency_key' => 'INTRANET|COMPENSACIO|COMMAND:' . $command,
    'amount' => '10.25', 'movement_date' => '2026-10-21',
    'notes' => 'Compensació legítima', 'correlation_id' => $command,
];
creditCheck('no enrollment preserves exact canonical command and notes', static function () use ($input, $command, $expected): void {
    if (Uc002CreditApplicationInput::build($input, $command, '10.25') !== $expected) {
        throw new RuntimeException('Incorrect compensation command');
    }
});
foreach ([12, '12', PHP_INT_MAX, (string) PHP_INT_MAX] as $id) {
    creditCheck('canonical positive enrollment: ' . get_debug_type($id), static function () use ($input, $command, $expected, $id): void {
        $result = Uc002CreditApplicationInput::build($input + ['target_enrollment_id' => $id], $command, '10.25');
        if ($result !== ($expected + ['target_enrollment_id' => (int) $id])) {
            throw new RuntimeException('Valid enrollment identity changed');
        }
    });
}
creditCheck('empty optional enrollment never becomes zero', static function () use ($input, $command, $expected): void {
    $result = Uc002CreditApplicationInput::build($input + ['target_enrollment_id' => ''], $command, '10.25');
    if ($result !== $expected) throw new RuntimeException('Empty selection must not add an enrollment');
});
foreach (['12abc', '1e2', '1.2', '012', '0', ' 12 ', '-12', '+12',
    (string) PHP_INT_MAX . '0', 0, -1, null, true, false, 12.0, [12], ['id' => 12]] as $bad) {
    creditCheck('reject noncanonical target: ' . json_encode($bad), static function () use ($input, $command, $bad): void {
        creditReject(fn () => Uc002CreditApplicationInput::build(
            $input + ['target_enrollment_id' => $bad], $command, '10.25'
        ));
    });
}
foreach ([null, 4, [], ['example'], true] as $bad) {
    creditCheck('reject nontext note: ' . get_debug_type($bad), static function () use ($input, $command, $bad): void {
        creditReject(fn () => Uc002CreditApplicationInput::build(
            array_replace($input, ['notes' => $bad]), $command, '10.25'
        ));
    });
}
creditCheck('overlong Unicode notes are rejected', static function () use ($input, $command): void {
    creditReject(fn () => Uc002CreditApplicationInput::build(
        array_replace($input, ['notes' => str_repeat('é', 501)]), $command, '10.25'
    ));
});
creditCheck('invalid UTF-8 notes are rejected', static function () use ($input, $command): void {
    creditReject(fn () => Uc002CreditApplicationInput::build(
        array_replace($input, ['notes' => "\xC3\x28"]), $command, '10.25'
    ));
});
foreach ([null, [], 20261021, '', ' '] as $bad) {
    creditCheck('reject missing/nontext movement date', static function () use ($input, $command, $bad): void {
        creditReject(fn () => Uc002CreditApplicationInput::build(
            array_replace($input, ['movement_date' => $bad]), $command, '10.25'
        ));
    });
}
foreach (['not-uuid', '11111111-1111-1111-8111-111111111111'] as $bad) {
    creditCheck('reject malformed or nonv4 command ID', static function () use ($input, $bad): void {
        creditReject(fn () => Uc002CreditApplicationInput::build($input, $bad, '10.25'));
    });
}
creditCheck('staged endpoint dispatches only the helper-built credit payload', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/efectuarPagament.php');
    $start = strpos($source, "if (\$action === 'ISSUE_AND_PAY')");
    $credit = strpos($source, "if ((\$decision['action'] ?? '') === 'APPLY_CREDIT')");
    $helper = strpos($source, 'Uc002CreditApplicationInput::build(');
    $dispatch = strpos($source, '$client->applyCredit(');
    if ($start === false || $credit === false || $helper === false || $dispatch === false
        || !($start < $credit && $credit < $helper && $helper < $dispatch)
        || !str_contains($source, "require_once \$root . '/Uc002CreditApplicationInput.php';")
        || !str_contains($source, 'http_response_code(503);')
        || str_contains($source, "(int) (\$input['target_enrollment_id'] ?? 0)")
    ) throw new RuntimeException('Credit adapter not wired before SIF command');
});
printf("UC002 credit input boundary: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
