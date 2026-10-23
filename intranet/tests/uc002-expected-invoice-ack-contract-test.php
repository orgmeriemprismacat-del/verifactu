<?php
declare(strict_types=1);

/** UC-002: the paid invoice must match the requested invoice; no SIF/DB calls. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/SifPaymentCommandResult.php';

$expected = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$foreign  = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$payment  = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
$base = ['_http_status' => 200, 'ok' => true,
    'uuid_payment' => $payment, 'idempotency_reused' => false];
$pass = 0;
$fail = 0;
$check = static function (string $label, array $reply, bool $requireInvoice,
    ?string $expectedInvoice, bool $shouldConfirm) use (&$pass, &$fail): void {
    try {
        $calls = 0;
        $reads = 0;
        $result = SifPaymentCommandResult::execute(
            static function () use ($reply, &$calls): array { ++$calls; return $reply; },
            static function () use (&$reads): array {
                ++$reads;
                return ['read_integrity' => true];
            },
            $requireInvoice, $expectedInvoice
        );
        if ($calls !== 1 || $reads !== ($shouldConfirm ? 1 : 0)
            || ($result['ok'] ?? null) !== $shouldConfirm
            || ($result['command_confirmed'] ?? null) !== $shouldConfirm
            || ($result['recovery_required'] ?? null) !== !$shouldConfirm
            || ($result['mutation_performed'] ?? null) !== ($shouldConfirm ? !$reply['idempotency_reused'] : null)
            || (!$shouldConfirm && ($result['resolution'] ?? null) !== 'PAYMENT_RESULT_UNCONFIRMED')
        ) { throw new RuntimeException('Invalid acknowledgement or unexpected re-dispatch/refresh'); }
        ++$pass;
        echo "PASS $label\n";
    } catch (Throwable $error) {
        ++$fail;
        echo "FAIL $label: {$error->getMessage()}\n";
    }
};
foreach ([false, true] as $reused) {
    $ack = array_replace($base, ['idempotency_reused' => $reused]);
    $label = $reused ? 'idempotent reuse' : 'new payment';
    $check("$label ordinary API omits invoice UUID", $ack, false, $expected, true);
    $check("$label ordinary API exact invoice", $ack + ['uuid_factura' => $expected], false, $expected, true);
    $check("$label ordinary API uppercase invoice", $ack + ['uuid_factura' => strtoupper($expected)], false, $expected, true);
    $check("$label ordinary API foreign invoice", $ack + ['uuid_factura' => $foreign], false, $expected, false);
    $check("$label credit API exact invoice", $ack + ['uuid_factura' => $expected], true, $expected, true);
    $check("$label credit API missing invoice", $ack, true, $expected, false);
    $check("$label credit API foreign invoice", $ack + ['uuid_factura' => $foreign], true, $expected, false);
    $check("$label issue-and-pay requires fiscal UUID", $ack, true, null, false);
}
foreach (['bad-uuid', '', '00000000-0000-0000-0000-000000000000'] as $badExpected) {
    $check('malformed expected invoice blocks ACK: '.($badExpected ?: '(empty)'),
        $base + ['uuid_factura' => $expected], false, $badExpected, false);
}
foreach ([null, 5, [], false, 'not-a-uuid'] as $invalidInvoice) {
    $check('malformed response invoice blocks acknowledgement: '.get_debug_type($invalidInvoice),
        $base + ['uuid_factura' => $invalidInvoice], false, $expected, false);
}
$check('explicit original invoice not required for initial issueInvoice payment',
    $base + ['uuid_factura' => $expected], true, null, true);
$check('HTTP 202 is not definitive even with matching invoice',
    array_replace($base, ['_http_status' => 202, 'uuid_factura' => $expected]), true, $expected, false);
$check('explicit recovery flag contradicting ACK refuses invoice',
    $base + ['uuid_factura' => $expected, 'recovery_required' => true], true, $expected, false);
printf("UC002 expected invoice ACK contract: %d PASS / %d FAIL\n", $pass, $fail);
exit($fail === 0 && $pass > 0 ? 0 : 1);
