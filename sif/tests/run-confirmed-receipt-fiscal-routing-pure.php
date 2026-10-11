<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;

$policy = new ConfirmedReceiptInvoiceRoutingPolicy();
$uuid1 = '11111111-1111-4111-8111-111111111111';
$uuid2 = '22222222-2222-4222-8222-222222222222';
$cases = [];
$coverage = static fn (string $uuid, int $order, string $total, string $paid): array =>
    ['uuid_factura' => $uuid, 'issue_order' => $order, 'covered_amount' => $total, 'allocated_before' => $paid];

$cases['first and second fractions get separate invoices'] = static function () use ($policy): void {
    $first = $policy->plan('90.00', '0.00', '50.00', [], 100, 'REDSYS|FIRST');
    $second = $policy->plan('90.00', '50.00', '40.00', [
        ['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'issue_order' => 1, 'covered_amount' => '50.00', 'allocated_before' => '50.00']
    ], 100, 'REDSYS|SECOND');
    assertSame('50.00', $first['new_invoice_amount']);
    assertSame('40.00', $second['new_invoice_amount']);
    assertSame('0.00', $second['pending_payment_after']);
    assertSame(false, $first['invoice_idempotency_key'] === $second['invoice_idempotency_key']);
};

$cases['previous full invoice prevents new issue'] = static function () use ($policy, $coverage, $uuid1): void {
    $plan = $policy->plan('150.00', '50.00', '40.00', [
        $coverage($uuid1, 1, '150.00', '50.00')
    ], 21, 'REDSYS|SECOND');
    assertSame('REGISTER_COLLECTION_ON_ISSUED_INVOICES', $plan['fiscal_action']);
    assertSame(null, $plan['new_invoice_amount']);
    assertSame([['uuid_factura' => $uuid1, 'amount' => '40.00']], $plan['invoice_allocations']);
};

$cases['partially invoiced earlier amounts do not block next invoice'] = static function () use ($policy, $coverage, $uuid1): void {
    $plan = $policy->plan('150.00', '60.00', '40.00', [$coverage($uuid1, 1, '60.00', '60.00')], 22, 'BANK|SECOND');
    assertSame([], $plan['invoice_allocations']);
    assertSame('40.00', $plan['new_invoice_amount']);
    assertSame('50.00', $plan['unbilled_contract_after']);
};

$cases['mixed one receipt covers old invoice balance and new invoice'] = static function () use ($policy, $coverage, $uuid1): void {
    $plan = $policy->plan('150.00', '50.00', '50.00', [$coverage($uuid1, 1, '70.00', '50.00')], 23, 'BANK|THIRD');
    assertSame([['uuid_factura' => $uuid1, 'amount' => '20.00']], $plan['invoice_allocations']);
    assertSame('30.00', $plan['new_invoice_amount']);
    assertSame('ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER', $plan['fiscal_action']);
};

$cases['one receipt distributes across two issued invoices'] = static function () use ($policy, $coverage, $uuid1, $uuid2): void {
    $plan = $policy->plan('150.00', '0.00', '90.00', [
        $coverage($uuid2, 2, '40.00', '0.00'),
        $coverage($uuid1, 1, '60.00', '0.00'),
    ], 24, 'REDSYS|GROUP');
    assertSame([['uuid_factura' => $uuid1, 'amount' => '60.00'], ['uuid_factura' => $uuid2, 'amount' => '30.00']], $plan['invoice_allocations']);
    assertSame(null, $plan['new_invoice_amount']);
};

$cases['preinvoice-required recipient must not receive retroactive new invoice'] = static function () use ($policy): void {
    assertRejected(fn () => $policy->plan('150.00', '0.00', '50.00', [], 25, 'REDSYS|CORPORATE', 'PREINVOICE_REQUIRED'));
};

$cases['unreconciled historical payment blocks invoicing'] = static function () use ($policy): void {
    assertRejected(fn () => $policy->plan('150.00', '50.00', '30.00', [], 26, 'REDSYS|SECOND'));
};

$cases['duplicate and overlapping invoice coverage blocks invoicing'] = static function () use ($policy, $coverage, $uuid1): void {
    assertRejected(fn () => $policy->plan('150.00', '0.00', '20.00', [
        $coverage($uuid1, 1, '60.00', '0.00'), $coverage($uuid1, 2, '40.00', '0.00')
    ], 27, 'BANK|DUPLICATE'));
    assertRejected(fn () => $policy->plan('150.00', '0.00', '20.00', [
        $coverage($uuid1, 1, '80.00', '0.00'),
        $coverage('22222222-2222-4222-8222-222222222222', 2, '80.00', '0.00'),
    ], 27, 'BANK|OVERLAP'));
};

$cases['reject overcollection and nonexact amounts'] = static function () use ($policy, $coverage, $uuid1): void {
    assertRejected(fn () => $policy->plan('150.00', '100.00', '50.01', [$coverage($uuid1, 1, '100.00', '100.00')], 28, 'EXCESS'));
    assertRejected(fn () => $policy->plan('150.00', '0.00', '0.001', [], 28, 'FRACTIONAL_CENT'));
    assertRejected(fn () => $policy->plan('150.00', '0.00', '5.00', [], 28, 'X', 'UNKNOWN'));
};

$cases['same real receipt is deterministically idempotent'] = static function () use ($policy): void {
    $a = $policy->plan('150.00', '0.00', '50.00', [], 29, 'REDSYS|SAME');
    $b = $policy->plan('150.00', '0.00', '50.00', [], 29, 'REDSYS|SAME');
    assertSame($a, $b);
};

function assertSame(mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . json_encode($expected) . ', received ' . json_encode($actual));
    }
}
function assertRejected(callable $fn): void {
    try {
        $fn();
    } catch (SifException $error) {
        return;
    }
    throw new RuntimeException('Expected validation/conflict, got accepted');
}

$passed = 0;
$failed = 0;
foreach ($cases as $name => $fn) {
    try {
        $fn();
        echo "[PASS] {$name}\n";
        $passed++;
    } catch (Throwable $error) {
        echo "[FAIL] {$name}: {$error->getMessage()}\n";
        $failed++;
    }
}
echo "Confirmed receipt fiscal routing: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);

