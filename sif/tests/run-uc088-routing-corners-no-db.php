<?php

declare(strict_types=1);

// UC-088: independent routing corner cases against the canonical pure policy.
// No DB, Redsys, invoices, payments, flags or AEAT.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;

$passed = 0;
$pass = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('UC-088 routing FAIL: ' . $label);
    }
    ++$passed;
};
$reject = static function (callable $run, int $code, string $label) use ($pass): void {
    try {
        $run();
    } catch (SifException $error) {
        $pass($error->getCode() === $code, $label . ' code');
        return;
    }
    throw new RuntimeException('UC-088 routing FAIL: accepted ' . $label);
};

$policy = new ConfirmedReceiptInvoiceRoutingPolicy();
$a = '11111111-1111-4111-8111-111111111111';
$b = '22222222-2222-4222-8222-222222222222';
$coverage = [
    ['uuid_factura' => $b, 'issue_order' => 2, 'covered_amount' => '40.00', 'allocated_before' => '0.00'],
    ['uuid_factura' => $a, 'issue_order' => 1, 'covered_amount' => '30.00', 'allocated_before' => '0.00'],
];
$sorted = $policy->plan('70.00', '0.00', '70.00', $coverage, 71, 'receipt-ordered');
$pass($sorted['invoice_allocations'] === [
    ['uuid_factura' => $a, 'amount' => '30.00'],
    ['uuid_factura' => $b, 'amount' => '40.00'],
], 'issued invoices sorted by original immutable order');
$pass($sorted['new_invoice_amount'] === null && $sorted['invoice_idempotency_key'] === null,
    'fully existing fiscal coverage does not create an invoice key');

$duplicateOrder = $coverage;
$duplicateOrder[0]['issue_order'] = 1;
$reject(fn () => $policy->plan('70.00', '0.00', '70.00', $duplicateOrder, 71, 'receipt'),
    409, 'duplicate immutable issue order');
$duplicateUuid = $coverage;
$duplicateUuid[0]['uuid_factura'] = strtoupper($a);
$reject(fn () => $policy->plan('70.00', '0.00', '70.00', $duplicateUuid, 71, 'receipt'),
    409, 'duplicate fiscal UUID regardless of case');
$reject(fn () => $policy->plan('70.00', '1.00', '60.00', $coverage, 71, 'receipt'),
    409, 'prior paid amount does not match allocated invoices');
$reject(fn () => $policy->plan('70.00', '0.00', '70.01', $coverage, 71, 'receipt'),
    409, 'receipt exceeds remaining balance');
$reject(fn () => $policy->plan('70.00', '0.00', '1.001', $coverage, 71, 'receipt'),
    422, 'subcent receipt amount');
$reject(fn () => $policy->plan('70.00', '0.00', '20.00', [], 0, 'receipt'),
    422, 'missing positive IDPAG');
$reject(fn () => $policy->plan('70.00', '0.00', '20.00', [], 71, ' '),
    422, 'blank external receipt reference');
$reject(fn () => $policy->plan('70.00', '0.00', '20.00', [
    ['uuid_factura' => $a, 'issue_order' => 1, 'covered_amount' => '10.00', 'allocated_before' => '0.00'],
], 71, 'receipt', 'PREINVOICE_REQUIRED'), 409, 'mandatory preinvoice incomplete');

$one = $policy->plan('100.00', '0.00', '30.00', [], 71, 'receipt-stable');
$again = $policy->plan('100.00', '0.00', '30.00', [], 71, 'receipt-stable');
$another = $policy->plan('100.00', '0.00', '30.00', [], 71, 'receipt-other');
$pass(is_string($one['invoice_idempotency_key'])
    && $one['invoice_idempotency_key'] === $again['invoice_idempotency_key'],
    'same receipt reference produces the same invoice idempotency key');
$pass($one['invoice_idempotency_key'] !== $another['invoice_idempotency_key'],
    'different receipt references produce different invoice keys');

$previous = [['uuid_factura' => $a, 'issue_order' => 1,
    'covered_amount' => '30.00', 'allocated_before' => '10.00']];
$partial = $policy->plan('100.00', '10.00', '20.00', $previous, 71, 'receipt-prior');
$pass($partial['new_invoice_amount'] === null
    && $partial['invoice_allocations'] === [['uuid_factura' => $a, 'amount' => '20.00']],
    'later collection only consumes remaining prior fiscal coverage');

echo "UC-088 routing corner cases: {$passed} PASS, 0 FAIL (pure, no DB)\n";
