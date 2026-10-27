<?php

declare(strict_types=1);

// UC-015: exercise the real pure proposed-settlement guard without PDO, Redis,
// MySQL, Redsys, SMTP, invoices, or the actual fiscal worker.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackMultiRecipientAtomicResultGuard as Guard;

$charge = '55555555-5555-4555-8555-555555555555';
$f1a = '22222222-2222-4222-8222-222222222222';
$f1b = '33333333-3333-4333-8333-333333333333';
$lineA = 'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$lineB = 'bbbb0002-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$plan = [
    'uuid_operation' => '11111111-1111-4111-8111-111111111111',
    'receipt_amount' => '0.02', 'idpag' => 940, 'ds_order' => '123456789012',
    'currency' => 'EUR',
    'required_charge_count' => 1, 'new_invoice_partitions' => [],
    'existing_invoice_allocations' => [
        ['uuid_factura' => $f1a, 'recipient_key' => 'NIF:12345678Z', 'amount' => '0.01'],
        ['uuid_factura' => $f1b, 'recipient_key' => 'NIF:B12345678', 'amount' => '0.01'],
    ],
    'enrollment_allocations' => [
        ['id_insc' => 701, 'uuid_line' => $lineA, 'invoice_uuid' => $f1a, 'amount' => '0.01'],
        ['id_insc' => 702, 'uuid_line' => $lineB, 'invoice_uuid' => $f1b, 'amount' => '0.01'],
    ],
];
$payment = [
    'uuid_payment' => $charge, 'ds_order' => '123456789012', 'idpag' => 940,
    'movement_type' => 'CHARGE', 'status' => 'CONFIRMED',
    'source_channel' => 'REDSYS', 'amount' => '0.02',
    'invoice_allocations' => [
        ['uuid_payment' => $charge, 'uuid_factura' => $f1a, 'amount' => '0.01'],
        ['uuid_payment' => $charge, 'uuid_factura' => $f1b, 'amount' => '0.01'],
    ],
];
$lots = [
    ['id_insc' => 701, 'uuid_line' => $lineA, 'uuid_factura' => $f1a,
        'amount' => '0.01', 'uuid_payment' => $charge, 'movement_type' => 'EXTERNAL_ALLOCATION',
        'verified_source' => 'SIF_IMMUTABLE_ORIGIN'],
    ['id_insc' => 702, 'uuid_line' => $lineB, 'uuid_factura' => $f1b,
        'amount' => '0.01', 'uuid_payment' => $charge, 'movement_type' => 'EXTERNAL_ALLOCATION',
        'verified_source' => 'SIF_IMMUTABLE_ORIGIN'],
];

$passed = 0;
$accept = static function(array $p, array $payment, array $lots, string $label) use (&$passed): void {
    Guard::assertMatches($p, [], $payment, $lots);
    ++$passed;
};
$reject = static function(array $p, array $payment, array $lots, int $status, string $label)
    use (&$passed): void {
    try {
        Guard::assertMatches($p, [], $payment, $lots);
    } catch (SifException $error) {
        if ($error->getCode() !== $status) {
            throw new RuntimeException('Wrong status for ' . $label . ': ' . $error->getCode());
        }
        ++$passed;
        return;
    }
    throw new RuntimeException('Accepted invalid ' . $label);
};

$accept($plan, $payment, $lots, 'exact two-F1 one-CHARGE allocation');
$text = $payment;
$text['idpag'] = '940';
$accept($plan, $text, $lots, 'canonical PDO decimal IDPAG');

foreach ([true, '1', 1.0, '01', false, 0, 2, null] as $index => $raw) {
    $bad = $plan;
    $bad['required_charge_count'] = $raw;
    $reject($bad, $payment, $lots, 422, 'required CHARGE count ' . $index);
}
foreach ([true, false, 940.0, '0940', '940junk', '9.4e2',
    [], ['940'], null, '9223372036854775808'] as $index => $raw) {
    $bad = $payment;
    $bad['idpag'] = $raw;
    $reject($plan, $bad, $lots, 409, 'IDPAG alias ' . $index);
}
$wrongCurrency = $plan;
$wrongCurrency['currency'] = 'USD';
$reject($wrongCurrency, $payment, $lots, 422, 'wrong frozen receipt currency');
$wrongOperation = $plan;
$wrongOperation['uuid_operation'] = ['forged'];
$reject($wrongOperation, $payment, $lots, 422, 'wrong frozen operation UUID');
$wrongOrder = $plan;
$wrongOrder['ds_order'] = '123456789012junk';
$reject($wrongOrder, $payment, $lots, 422, 'Redsys DS_ORDER format');

$badOld = $plan;
$badOld['existing_invoice_allocations'][0]['amount'] = '0.00';
$reject($badOld, $payment, $lots, 422, 'zero planned F1');
$badCharge = $payment;
$badCharge['invoice_allocations'][1]['amount'] = '0.00';
$reject($plan, $badCharge, $lots, 409, 'zero persisted invoice allocation');
$badLotPlan = $plan;
$badLotPlan['enrollment_allocations'][0]['amount'] = '0.00';
$reject($badLotPlan, $payment, $lots, 422, 'zero planned enrollment lot');
$badLot = $lots;
$badLot[0]['amount'] = '0.00';
$reject($plan, $payment, $badLot, 409, 'zero persisted enrollment lot');
foreach ([[], 'not-a-uuid', null] as $index => $value) {
    $badPlan = $plan;
    $badPlan['enrollment_allocations'][0]['uuid_line'] = $value;
    $reject($badPlan, $payment, $lots, 422, 'planned UUID line ' . $index);
    $badReal = $lots;
    $badReal[0]['uuid_line'] = $value;
    $reject($plan, $payment, $badReal, 422, 'persisted UUID line ' . $index);
}


// New F1 evidence must be tied to the unique frozen operation, DS_ORDER and
// recipient, not merely a syntactically plausible 64-char digest.
$newKey = 'SIF|PACK|MULTI|' . hash('sha256',
    $plan['uuid_operation'] . '|' . $plan['ds_order'] . '|NIF:B12345678');
$newPlan = $plan;
$newPlan['existing_invoice_allocations'] = [$plan['existing_invoice_allocations'][0]];
$newPlan['new_invoice_partitions'] = [[
    'recipient_key' => 'NIF:B12345678',
    'invoice_idempotency_key' => $newKey,
    'inscription_ids' => [702],
    'amount' => '0.01',
    'line_allocations' => [
        ['uuid_line' => $lineB, 'id_insc' => 702, 'amount' => '0.01'],
    ],
]];
$newPlan['enrollment_allocations'][1]['invoice_uuid'] = null;
$newPlan['enrollment_allocations'][1]['recipient_key'] = 'NIF:B12345678';
$newEvidence = [[
    'uuid_factura' => $f1b, 'recipient_key' => 'NIF:B12345678',
    'invoice_idempotency_key' => $newKey, 'amount' => '0.01',
    'invoice_status' => 'ISSUED_F1_UNRECTIFIED',
]];
Guard::assertMatches($newPlan, $newEvidence, $payment, $lots);
++$passed;
foreach ([
    'foreign hash' => 'SIF|PACK|MULTI|' . str_repeat('a', 64),
    'uppercase digest' => strtoupper($newKey),
    'invalid format' => 'SIF|PACK|MULTI|bad',
] as $why => $foreignKey) {
    $forged = $newPlan;
    $forged['new_invoice_partitions'][0]['invoice_idempotency_key'] = $foreignKey;
    try {
        Guard::assertMatches($forged, $newEvidence, $payment, $lots);
    } catch (SifException $error) {
        if ($error->getCode() !== 422) throw $error;
        ++$passed;
        continue;
    }
    throw new RuntimeException('Accepted ' . $why);
}
$otherOperation = $newPlan;
$otherOperation['uuid_operation'] = '99999999-9999-4999-8999-999999999999';
try {
    Guard::assertMatches($otherOperation, $newEvidence, $payment, $lots);
    throw new RuntimeException('Accepted other operation with old F1 idempotency key');
} catch (SifException $error) {
    if ($error->getCode() !== 422) throw $error;
    ++$passed;
}
echo "UC015 proposed PACK atomic scalar boundary: {$passed}/{$passed} PASS (no DB)\n";
