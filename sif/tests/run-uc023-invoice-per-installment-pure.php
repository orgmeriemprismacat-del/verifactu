<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseInstallmentInvoicePolicy;

$policy = new CourseInstallmentInvoicePolicy();
$passed = 0;
$test = static function (string $title, callable $fn) use (&$passed): void {
    $fn();
    $passed++;
    echo "PASS {$title}\n";
};
$eq = static function ($expect, $actual): void {
    if ($expect !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expect, true) . ', got ' . var_export($actual, true));
    }
};
$reject = static function (callable $call): void {
    try {
        $call();
    } catch (SifException $e) {
        return;
    }
    throw new RuntimeException('Policy permitted an invalid invoice');
};

$test('first 50 EUR advance creates 50 EUR invoice', static function () use ($policy, $eq): void {
    $first = $policy->plan('90.00', '0.00', '0.00', '50.00', 100, 'REDSYS|ORDER:1234', true);
    $eq('ISSUE_ADVANCE_INVOICE', $first['fiscal_action']);
    $eq('50.00', $first['invoice_amount']);
    $eq('40.00', $first['pending_after']);
    $eq(true, $first['issue_new_invoice']);
});
$test('second 40 EUR advance creates independent 40 EUR invoice', static function () use ($policy, $eq): void {
    $second = $policy->plan('90.00', '50.00', '50.00', '40.00', 100, 'REDSYS|ORDER:5678', true);
    $eq('40.00', $second['invoice_amount']);
    $eq('0.00', $second['pending_after']);
    $eq(true, $second['issue_new_invoice']);
});
$test('distinct receipts get distinct invoice keys', static function () use ($policy, $eq): void {
    $first = $policy->plan('90.00', '0.00', '0.00', '50.00', 100, 'REDSYS|ORDER:1234', true);
    $second = $policy->plan('90.00', '50.00', '50.00', '40.00', 100, 'REDSYS|ORDER:5678', true);
    $eq(false, $first['invoice_idempotency_key'] === $second['invoice_idempotency_key']);
});
$test('replay of same receipt is deterministically keyed', static function () use ($policy, $eq): void {
    $first = $policy->plan('90.00', '0.00', '0.00', '50.00', 100, 'REDSYS|ORDER:1234', true);
    $retry = $policy->plan('90.00', '0.00', '0.00', '50.00', 100, 'REDSYS|ORDER:1234', true);
    $eq($first['invoice_idempotency_key'], $retry['invoice_idempotency_key']);
});
$test('existing full invoice receives payments without a second invoice', static function () use ($policy, $eq): void {
    $result = $policy->plan('90.00', '50.00', '0.00', '40.00', 100, 'REDSYS|ORDER:5678', false, 'invoice-full-1', '90.00');
    $eq('REGISTER_COLLECTION_ON_ISSUED_INVOICE', $result['fiscal_action']);
    $eq(false, $result['issue_new_invoice']);
    $eq('invoice-full-1', $result['uuid_factura']);
});
$test('unreconciled historic advance blocks new invoice', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '50.00', '0.00', '40.00', 100, 'REDSYS|ORDER:5678', true));
});
$test('academic course already started still allows independently invoicing confirmed receipt', static function () use ($policy, $eq): void {
    $result = $policy->plan('90.00', '0.00', '0.00', '50.00', 100, 'REDSYS|ORDER:1234', false);
    $eq('ISSUE_INSTALLMENT_INVOICE', $result['fiscal_action']);
    $eq('50.00', $result['invoice_amount']);
    $eq(true, $result['issue_new_invoice']);
});
$test('late second receipt gets new invoice only for uninvoiced amount', static function () use ($policy, $eq): void {
    $result = $policy->plan('90.00', '50.00', '50.00', '40.00', 100, 'REDSYS|ORDER:5678', false);
    $eq('ISSUE_INSTALLMENT_INVOICE', $result['fiscal_action']);
    $eq('40.00', $result['invoice_amount']);
});
$test('course completion never triggers invoice for private exempt unpaid debt by itself', static function () use ($policy, $eq): void {
    $result = $policy->unpaidObligation('90.00', '50.00', false);
    $eq('KEEP_UNINVOICED_DEBT', $result['fiscal_action']);
    $eq('40.00', $result['debt_pending']);
    $eq(false, $result['issue_new_invoice']);
});
$test('early billing requirement is escalated independently of the payment plan', static function () use ($policy, $eq): void {
    $result = $policy->unpaidObligation('90.00', '0.00', true);
    $eq('REQUIRES_EARLY_INVOICE_REVIEW', $result['fiscal_action']);
    $eq('90.00', $result['debt_pending']);
    $eq(false, $result['issue_new_invoice']);
});
$test('no duplicate when full invoice and prior advance both exist', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '50.00', '50.00', '40.00', 100, 'REDSYS|ORDER:5678', false, 'invoice-full-1', '90.00'));
});
$test('overpayment or negative money is blocked', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '50.00', '50.00', '40.01', 100, 'REDSYS|ORDER:5678', true));
    $reject(static fn () => $policy->plan('90.00', '-5.00', '0.00', '50.00', 100, 'REDSYS|ORDER:1234', true));
});
$test('three fractional digits not silently rounded', static function () use ($policy, $reject): void {
    $reject(static fn () => $policy->plan('90.00', '0.00', '0.00', '50.001', 100, 'REDSYS|ORDER:1234', true));
});

echo "UC023 policy: {$passed} PASS\n";

