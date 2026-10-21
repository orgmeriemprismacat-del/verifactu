<?php

declare(strict_types=1);

/** UC-002 invoice+payment acknowledgement; no database, HTTP or fiscal write. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/SifPaymentCommandResult.php';

$passed = $failed = 0;
$check = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); ++$passed; echo "PASS {$name}\n"; }
    catch (Throwable $e) { ++$failed; echo "FAIL {$name}: {$e->getMessage()}\n"; }
};
$paymentUuid = '11111111-1111-4111-8111-111111111111';
$invoiceUuid = '22222222-2222-4222-8222-222222222222';
$base = [
    '_http_status' => 200, 'ok' => true, 'uuid_payment' => $paymentUuid,
    'uuid_factura' => $invoiceUuid, 'idempotency_reused' => false,
];
$assert = static function (bool $condition): void {
    if (!$condition) throw new RuntimeException('Acknowledgement contract changed');
};
foreach ([false, true] as $reused) {
    $check('complete issued invoice and payment, reused=' . ($reused ? 'true' : 'false'), static function () use ($base, $reused, $assert, $paymentUuid, $invoiceUuid): void {
        $called = 0;
        $result = SifPaymentCommandResult::execute(static function () use ($base, $reused, &$called): array {
            ++$called; return array_replace($base, ['idempotency_reused' => $reused]);
        }, null, true);
        $assert($called === 1 && $result['command_confirmed'] === true && $result['recovery_required'] === false
            && $result['uuid_factura'] === $invoiceUuid && $result['uuid_payment'] === $paymentUuid
            && $result['mutation_performed'] === !$reused);
    });
}
foreach ([
    'missing fiscal UUID' => ['uuid_factura' => null],
    'number fiscal UUID' => ['uuid_factura' => 42],
    'malformed fiscal UUID' => ['uuid_factura' => 'invalid'],
    'empty fiscal UUID' => ['uuid_factura' => ''],
    'nil fiscal UUID' => ['uuid_factura' => '00000000-0000-0000-0000-000000000000'],
    'missing payment UUID' => ['uuid_payment' => null],
    'string reuse bit' => ['idempotency_reused' => 'false'],
    'HTTP failure' => ['_http_status' => 500],
    'logical failure' => ['ok' => false],
] as $name => $mutation) {
    $check($name . ': uncertain; no retry or proof of rollback', static function () use ($base, $mutation, $assert): void {
        $called = 0; $reads = 0;
        $result = SifPaymentCommandResult::execute(
            static function () use ($base, $mutation, &$called): array { ++$called; return array_replace($base, $mutation); },
            static function () use (&$reads): array { ++$reads; return ['read_integrity' => true]; },
            true
        );
        $assert($called === 1 && $reads === 0 && $result['command_confirmed'] === false
            && $result['ok'] === false && $result['mutation_performed'] === null
            && $result['recovery_required'] === true);
    });
}
$check('ordinary payment unaffected by lack of invoice UUID', static function () use ($base, $assert): void {
    $reply = $base; unset($reply['uuid_factura']);
    $result = SifPaymentCommandResult::execute(static fn(): array => $reply);
    $assert($result['command_confirmed'] === true && $result['recovery_required'] === false);
});
$check('invoice-mode ACK failure must not consume draft', static function () use ($assert): void {
    $controller = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/efectuarPagament.php');
    $start = strpos($controller, "if (\$action === 'ISSUE_AND_PAY')");
    $end = strpos($controller, '$uuidFactura =', $start);
    if ($start === false || $end === false) throw new RuntimeException('Controller branch missing');
    $invoiceBranch = substr($controller, $start, $end - $start);
    $guard = strpos($invoiceBranch, 'SifPaymentCommandResult::execute(');
    $strict = strpos($invoiceBranch, 'null, true');
    $checkStatus = strpos($invoiceBranch, 'if ($status >= 400 || $status === 0)');
    $unset = strpos($invoiceBranch, "unset(\$_SESSION['sif_payment_invoice_drafts'][\$draftId]);");
    $assert($guard !== false && $strict !== false && $checkStatus !== false && $unset !== false
        && $guard < $strict && $strict < $checkStatus && $checkStatus < $unset);
});
printf("UC002 invoice/payment ACK: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
