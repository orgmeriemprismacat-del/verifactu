<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;

// Regression independent de DEC-FRAC-2026-10-11-01/02/05; sense BD ni side effects.
$policy = new ConfirmedReceiptInvoiceRoutingPolicy();
$uuidA = '11111111-1111-4111-8111-111111111111';
$uuidB = '22222222-2222-4222-8222-222222222222';
$pass = 0;
$fail = 0;
$check = static function (string $label, callable $test) use (&$pass, &$fail): void {
    try {
        $test();
        ++$pass;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
};
$eq = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};
$reject = static function (callable $action): void {
    try {
        $action();
    } catch (SifException) {
        return;
    }
    throw new RuntimeException('Invalid fiscal routing was not rejected');
};

$check('first confirmed 40/90 issues exactly 40, not remaining debt', static function () use ($policy, $eq): void {
    $p = $policy->plan('90.00', '0.00', '40.00', [], 17, 'MANUAL:receipt-a');
    $eq('ISSUE_INVOICE_FOR_UNBILLED_RECEIPT', $p['fiscal_action']);
    $eq('40.00', $p['new_invoice_amount']);
    $eq('50.00', $p['pending_payment_after']);
    $eq([], $p['invoice_allocations']);
});
$check('full issued invoice is paid in two receipts with no new F1', static function () use ($policy, $eq, $uuidA): void {
    $first = $policy->plan('90.00', '0.00', '50.00', [[
        'uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '90.00', 'allocated_before' => '0.00',
    ]], 17, 'MANUAL:receipt-b');
    $eq(null, $first['new_invoice_amount']);
    $eq([['uuid_factura' => $uuidA, 'amount' => '50.00']], $first['invoice_allocations']);
    $second = $policy->plan('90.00', '50.00', '40.00', [[
        'uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '90.00', 'allocated_before' => '50.00',
    ]], 17, 'MANUAL:receipt-c');
    $eq('REGISTER_COLLECTION_ON_ISSUED_INVOICES', $second['fiscal_action']);
    $eq(null, $second['new_invoice_amount']);
    $eq('0.00', $second['pending_payment_after']);
});
$check('mixed receipt allocates 10 to old F1 and issues 40 only', static function () use ($policy, $eq, $uuidA): void {
    $p = $policy->plan('100.00', '20.00', '50.00', [[
        'uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '30.00', 'allocated_before' => '20.00',
    ]], 17, 'MANUAL:receipt-d');
    $eq('ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER', $p['fiscal_action']);
    $eq([['uuid_factura' => $uuidA, 'amount' => '10.00']], $p['invoice_allocations']);
    $eq('40.00', $p['new_invoice_amount']);
    $eq('30.00', $p['pending_payment_after']);
});
$check('allocations follow immutable issue_order, not row input order', static function () use ($policy, $eq, $uuidA, $uuidB): void {
    $p = $policy->plan('100.00', '10.00', '35.00', [
        ['uuid_factura' => $uuidB, 'issue_order' => 2, 'covered_amount' => '30.00', 'allocated_before' => '0.00'],
        ['uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '20.00', 'allocated_before' => '10.00'],
    ], 17, 'MANUAL:receipt-e');
    $eq([['uuid_factura' => $uuidA, 'amount' => '10.00'], ['uuid_factura' => $uuidB, 'amount' => '25.00']], $p['invoice_allocations']);
    $eq(null, $p['new_invoice_amount']);
});
$check('invoice key is stable on replay but distinct across real receipts', static function () use ($policy, $eq): void {
    $p = $policy->plan('90.00', '0.00', '40.00', [], 17, 'MANUAL:receipt-f');
    $replay = $policy->plan('90.00', '0.00', '40.00', [], 17, 'MANUAL:receipt-f');
    $other = $policy->plan('90.00', '0.00', '40.00', [], 17, 'MANUAL:receipt-g');
    $eq($p['invoice_idempotency_key'], $replay['invoice_idempotency_key']);
    $eq(false, $p['invoice_idempotency_key'] === $other['invoice_idempotency_key']);
});
$check('PREINVOICE_REQUIRED blocks uncovered receipt', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '40.00', [], 17, 'MANUAL:receipt-h', 'PREINVOICE_REQUIRED'));
});
$check('PREINVOICE_REQUIRED allows collection against valid full invoice', static function () use ($policy, $eq, $uuidA): void {
    $p = $policy->plan('90.00', '0.00', '40.00', [[
        'uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '90.00', 'allocated_before' => '0.00',
    ]], 17, 'MANUAL:receipt-i', 'PREINVOICE_REQUIRED');
    $eq(null, $p['new_invoice_amount']);
});
$check('historic paid amount without invoice allocation blocks issuance', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '20.00', '40.00', [], 17, 'MANUAL:receipt-j'));
});
$check('duplicate invoice identity ignores UUID case', static function () use ($policy, $reject, $uuidA): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '30.00', [
        ['uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '30.00', 'allocated_before' => '0.00'],
        ['uuid_factura' => strtoupper($uuidA), 'issue_order' => 2, 'covered_amount' => '20.00', 'allocated_before' => '0.00'],
    ], 17, 'MANUAL:receipt-k'));
});
$check('duplicate issue ordering blocks ambiguous allocation', static function () use ($policy, $reject, $uuidA, $uuidB): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '30.00', [
        ['uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '30.00', 'allocated_before' => '0.00'],
        ['uuid_factura' => $uuidB, 'issue_order' => 1, 'covered_amount' => '20.00', 'allocated_before' => '0.00'],
    ], 17, 'MANUAL:receipt-l'));
});
$check('reject receipt amount zero and excess', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '0.00', [], 17, 'MANUAL:receipt-m'));
    $reject(static fn () => $policy->plan('90.00', '50.00', '40.01', [], 17, 'MANUAL:receipt-m'));
});
$check('reject third decimal and unknown fiscal timing', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '40.001', [], 17, 'MANUAL:receipt-n'));
    $reject(static fn () => $policy->plan('90.00', '0.00', '40', [], 17, 'MANUAL:receipt-n', 'OTHER'));
});
$check('reject missing immutable reference, IDPAG or malformed UUID', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '40.00', [], 17, ''));
    $reject(static fn () => $policy->plan('90.00', '0.00', '40.00', [], 0, 'MANUAL:receipt-o'));
    $reject(static fn () => $policy->plan('90.00', '0.00', '40.00', [[
        'uuid_factura' => 'not-an-uuid', 'issue_order' => 1, 'covered_amount' => '40.00', 'allocated_before' => '0.00',
    ]], 17, 'MANUAL:receipt-o'));
});

$check('reject invoice coverage greater than commercial contract', static function () use ($policy, $reject, $uuidA): void {
    $reject(static fn () => $policy->plan('80.00', '0.00', '10.00', [[
        'uuid_factura' => $uuidA, 'issue_order' => 1, 'covered_amount' => '90.00', 'allocated_before' => '0.00',
    ]], 17, 'MANUAL:receipt-p'));
});

echo "UC-023 confirmed-receipt routing audit: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
