<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Service\InstallmentInvoiceCoveragePlanner;
use Prisma\Sif\Exception\SifException;

$planner = new InstallmentInvoiceCoveragePlanner();
$pass = 0;
$check = static function (string $label, callable $fn) use (&$pass): void {
    $fn();
    ++$pass;
    echo "[PASS] {$label}\n";
};
$eq = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException(
            'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
};
$reject = static function (callable $fn): void {
    try {
        $fn();
    } catch (SifException $e) {
        return;
    }
    throw new RuntimeException('Unsafe invoice coverage plan was permitted');
};

$check('first paid advance -> first invoice of 50', static function () use ($planner, $eq): void {
    $plan = $planner->plan('90.00', '0.00', '50.00', []);
    $eq('ISSUE_RECEIPT_INVOICE', $plan['coverage_status']);
    $eq('50.00', $plan['new_invoice_amount']);
    $eq('40.00', $plan['pending_commercial_after']);
});
$check('prior fraction invoice does not block invoice for second fraction', static function () use ($planner, $eq): void {
    $plan = $planner->plan('90.00', '50.00', '40.00', [
        ['uuid_factura' => 'first-invoice', 'total' => '50.00', 'paid' => '50.00'],
    ]);
    $eq('ISSUE_RECEIPT_INVOICE', $plan['coverage_status']);
    $eq(true, $plan['issue_new_invoice']);
    $eq('40.00', $plan['new_invoice_amount']);
});
$check('full invoice issued before paying receives both receipts', static function () use ($planner, $eq): void {
    $first = $planner->plan('90.00', '0.00', '50.00', [
        ['uuid_factura' => 'invoice-full', 'total' => '90.00', 'paid' => '0.00'],
    ]);
    $eq('ALLOCATE_ONLY', $first['coverage_status']);
    $eq('50.00', $first['allocations_on_issued_invoices'][0]['amount']);
    $eq(false, $first['issue_new_invoice']);

    $second = $planner->plan('90.00', '50.00', '40.00', [
        ['uuid_factura' => 'invoice-full', 'total' => '90.00', 'paid' => '50.00'],
    ]);
    $eq('ALLOCATE_ONLY', $second['coverage_status']);
    $eq('40.00', $second['allocations_on_issued_invoices'][0]['amount']);
});
$check('partially issued unpaid invoice plus uncovered payment remainder', static function () use ($planner, $eq): void {
    $plan = $planner->plan('120.00', '20.00', '50.00', [
        ['uuid_factura' => 'prior-bill', 'total' => '50.00', 'paid' => '20.00'],
    ]);
    $eq('ALLOCATE_AND_ISSUE_REMAINDER', $plan['coverage_status']);
    $eq([['uuid_factura' => 'prior-bill', 'amount' => '30.00']], $plan['allocations_on_issued_invoices']);
    $eq('20.00', $plan['new_invoice_amount']);
});
$check('two separate prior invoices keep each issued identity', static function () use ($planner, $eq): void {
    $plan = $planner->plan('100.00', '30.00', '50.00', [
        ['uuid_factura' => 'invoice-a', 'total' => '30.00', 'paid' => '30.00'],
        ['uuid_factura' => 'invoice-b', 'total' => '40.00', 'paid' => '0.00'],
    ]);
    $eq([['uuid_factura' => 'invoice-b', 'amount' => '40.00']], $plan['allocations_on_issued_invoices']);
    $eq('10.00', $plan['new_invoice_amount']);
});
$check('never invoice the remaining debt without a receipt', static function () use ($planner, $reject): void {
    $reject(static fn () => $planner->plan('90.00', '50.00', '0.00', [
        ['uuid_factura' => 'first', 'total' => '50.00', 'paid' => '50.00'],
    ]));
});
$check('no overcharge, no duplicate coverage', static function () use ($planner, $reject): void {
    $reject(static fn () => $planner->plan('90.00', '50.00', '40.01', [
        ['uuid_factura' => 'first', 'total' => '50.00', 'paid' => '50.00'],
    ]));
    $reject(static fn () => $planner->plan('90.00', '50.00', '40.00', [
        ['uuid_factura' => 'all', 'total' => '90.00', 'paid' => '0.00'],
    ]));
    $reject(static fn () => $planner->plan('90.00', '0.00', '50.00', [
        ['uuid_factura' => 'a', 'total' => '50.00', 'paid' => '0.00'],
        ['uuid_factura' => 'A', 'total' => '40.00', 'paid' => '0.00'],
    ]));
});
$check('missing historical invoice scope must block execution', static function () use ($planner, $reject): void {
    $reject(static fn () => $planner->plan('90.00', '50.00', '40.00', []));
});
$check('reject amounts with a third decimal rather than rounding', static function () use ($planner, $reject): void {
    $reject(static fn () => $planner->plan('90.00', '0.00', '50.005', []));
});

echo "UC023 invoice-coverage planning: {$pass} PASS\n";

