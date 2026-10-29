<?php

declare(strict_types=1);

// UC-011: fake, read-only history fixtures. No DB, financial writes or AEAT.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentEconomicReconstructor;

if (PHP_SAPI !== 'cli') { exit(2); }

$passed = 0;
$failed = 0;
$engine = new HistoricalStudentEconomicReconstructor();
$check = static function (string $name, callable $verify) use (&$passed, &$failed): void {
    try {
        $verify();
        $passed++;
        echo "PASS {$name}\n";
    } catch (Throwable $failure) {
        $failed++;
        echo "FAIL {$name}: " . $failure->getMessage() . "\n";
    }
};
$assert = static function (bool $condition): void {
    if (!$condition) {
        throw new RuntimeException('ASSERT_FAILED');
    }
};
$invoice = static fn (string $uuid = 'invoice-1'): array => [
    'UUID_FACTURA' => $uuid,
    'NUM_VISIBLE' => $uuid === 'invoice-1' ? 'A2024/1' : 'A2024/2',
    'ESTAT_FACTURA' => 'HISTORICAL',
    'ESTAT_AEAT' => 'NO_VERIFACTU',
    'SOURCE_CHANNEL' => 'MIGRACIO',
];
$relation = static fn (int $id = 11, string $uuid = 'invoice-1'): array => [
    'UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'INSCRIPCIO',
    'RELATION_TYPE' => 'ORIGIN', 'SOURCE_ID' => (string) $id,
];
$payment = static fn (string $uuid = 'payment-1'): array => [
    'UUID_PAYMENT' => $uuid, 'TIPUS_MOVIMENT' => 'CHARGE',
    'ESTAT' => 'CONFIRMED', 'SOURCE_CHANNEL' => 'MIGRACIO',
    'IMPORT' => '80.00', 'DATA_MOVIMENT' => '2024-01-05 12:00:00',
];
$allocation = static fn (string $uuid = 'invoice-1'): array => [
    'ID' => '1', 'UUID_FACTURA' => $uuid, 'UUID_PAYMENT' => 'payment-1',
    'IMPORT_ASSIGNAT' => '80.00',
];
$enrollment = static fn (int $id, string $paid): array => [
    'ID' => (string) $id, 'CURS' => 'EDU01', 'ANY' => '2024', 'MES' => '10',
    'TIPUS_INSC' => 'I', 'DATA_INSC' => '2024-01-03 10:00:00',
    'A_PAGAR' => '80.00', 'PAGAMENT' => $paid,
    'DATA_PAG' => $paid === '0.00' ? null : '2024-01-05 12:00:00',
    'FRACCIONAT' => '0', 'FRACCIO' => '', 'IDPAG' => '700',
    'FACTURA_RELACIONADA' => null, 'DATA_BAIXA' => null,
];
$bundle = static fn (string $paid = '80.00'): array => [
    'student_key' => str_repeat('a', 64),
    'enrollments' => [$enrollment(11, $paid)],
    'invoices' => [$invoice()],
    'relations' => [$relation()],
    'payments' => [$payment()],
    'allocations' => [$allocation()],
];
$status = static fn (array $value): string =>
    $engine->reconstruct($value)['enrollments'][0]['reconciliation_status'];
$issues = static fn (array $value): array =>
    array_column($engine->reconstruct($value)['issues'], 'code');

$check('exact-verified-single-origin-retains-technical-review-match',
    static function () use ($bundle, $status, $assert): void {
        $assert($status($bundle()) === 'TECHNICAL_MATCH_REVIEW_REQUIRED');
    });
$check('equal-zero-without-confirmed-allocation-is-not-a-match',
    static function () use ($bundle, $status, $assert): void {
        $b = $bundle('0.00');
        $b['payments'] = []; $b['allocations'] = [];
        $assert($status($b) === 'REVIEW_REQUIRED');
    });
$check('shared-zero-invoice-never-claims-technical-match',
    static function () use ($bundle, $enrollment, $relation, $engine, $assert): void {
        $b = $bundle('0.00');
        $b['enrollments'][] = $enrollment(12, '0.00');
        $b['relations'][] = $relation(12);
        $b['payments'] = []; $b['allocations'] = [];
        $v = $engine->reconstruct($b);
        foreach ($v['enrollments'] as $summary) {
            $assert($summary['reconciliation_status'] === 'REVIEW_REQUIRED');
        }
        $assert(count(array_filter($v['issues'], static fn (array $i): bool =>
            $i['code'] === 'SHARED_INVOICE_UNALLOCATABLE')) === 2);
    });
$check('unverified-allocation-is-not-a-match-even-when-numeric-zero',
    static function () use ($bundle, $status, $issues, $assert): void {
        $b = $bundle('0.00'); $b['payments'] = [];
        $assert($status($b) === 'REVIEW_REQUIRED');
        $assert(in_array('PAYMENT_ALLOCATION_UNVERIFIED', $issues($b), true));
    });
$check('second-linked-invoice-without-allocation-is-not-a-match',
    static function () use ($bundle, $invoice, $relation, $status, $assert): void {
        $b = $bundle();
        $b['invoices'][] = $invoice('invoice-2');
        $b['relations'][] = $relation(11, 'invoice-2');
        $assert($status($b) === 'REVIEW_REQUIRED');
    });
$check('fiscal-classification-issue-prevents-technical-match',
    static function () use ($bundle, $status, $issues, $assert): void {
        $b = $bundle();
        $b['invoices'][0]['ESTAT_AEAT'] = 'PENDING';
        $assert($status($b) === 'REVIEW_REQUIRED');
        $assert(in_array('INVOICE_FISCAL_CLASSIFICATION_REVIEW', $issues($b), true));
    });
$check('lifecycle-review-evidence-prevents-technical-match',
    static function () use ($bundle, $status, $issues, $assert): void {
        $b = $bundle();
        $b['lifecycle'] = [[
            'kind' => 'COURSE_CHANGE', 'source_enrollment_id' => '11',
            'target_enrollment_id' => null, 'date' => '2024-02-01',
            'amount' => '0.00', 'evidence_ref' => 'PRIVATE_REVIEW_REFERENCE',
            'evidence_sha256' => str_repeat('c', 64),
        ]];
        $assert($status($b) === 'REVIEW_REQUIRED');
        $assert(in_array('LIFECYCLE_NO_AUTOMATIC_FUND_POSTING', $issues($b), true));
    });
$check('different-paid-snapshot-remains-review-only',
    static function () use ($bundle, $status, $assert): void {
        $assert($status($bundle('30.00')) === 'REVIEW_REQUIRED');
    });
$check('projection-does-not-post-payments-or-authoritative-debt',
    static function () use ($bundle, $engine, $assert): void {
        $v = $engine->reconstruct($bundle());
        $assert($v['fully_reconciled'] === false && $v['requires_review'] === true);
        $assert($v['economic_ledger_mutations'] === false
            && $v['fiscal_ledger_mutations'] === false);
        $assert($v['authoritative_pending_balance_cents'] === null);
    });

$check('partial-sif-payment-is-review-even-when-attributed-amount-matches',
    static function () use ($bundle, $status, $issues, $assert): void {
        $b = $bundle();
        $b['payments'][0]['IMPORT'] = '100.00';
        $assert($status($b) === 'REVIEW_REQUIRED');
        $assert(in_array('SIF_PAYMENT_ALLOCATION_INCOMPLETE', $issues($b), true));
    });
$check('global-sif-allocation-proof-keeps-valid-multi-invoice-split',
    static function () use ($bundle, $status, $assert): void {
        $b = $bundle();
        $b['payments'][0]['IMPORT'] = '100.00';
        $b['payment_allocation_totals_cents'] = ['payment-1' => 10000];
        $assert($status($b) === 'TECHNICAL_MATCH_REVIEW_REQUIRED');
    });
$check('globally-unallocated-payment-blocks-even-when-local-amount-is-exact',
    static function () use ($bundle, $status, $issues, $assert): void {
        $b = $bundle();
        $b['payment_allocation_totals_cents'] = ['payment-1' => 8000];
        $b['payments'][0]['IMPORT'] = '100.00';
        $assert($status($b) === 'REVIEW_REQUIRED');
        $assert(in_array('SIF_PAYMENT_ALLOCATION_INCOMPLETE', $issues($b), true));
    });
$check('standalone-overallocated-payment-rejected-before-attribution',
    static function () use ($bundle, $engine, $assert): void {
        $b = $bundle();
        $second = $b['allocations'][0];
        $second['ID'] = '2'; $second['IMPORT_ASSIGNAT'] = '10.00';
        $b['allocations'][] = $second;
        try {
            $engine->reconstruct($b);
        } catch (InvalidArgumentException $e) {
            $assert($e->getMessage() === 'SIF_PAYMENT_CONSERVATION_FAILED');
            return;
        }
        throw new RuntimeException('EXPECTED_CONSERVATION_FAILURE');
    });
$check('false-global-allocation-evidence-cannot-be-accepted',
    static function () use ($bundle, $engine, $assert): void {
        $b = $bundle();
        $b['payment_allocation_totals_cents'] = ['payment-1' => '8000'];
        try {
            $engine->reconstruct($b);
        } catch (InvalidArgumentException $e) {
            $assert($e->getMessage() === 'INVALID_PAYMENT_CONSERVATION_EVIDENCE');
            return;
        }
        throw new RuntimeException('EXPECTED_EVIDENCE_REJECTION');
    });

echo json_encode([
    'suite' => 'UC011_STUDENT_ECONOMIC_TECHNICAL_MATCH',
    'passed' => $passed, 'failed' => $failed,
    'mysql' => 'NOT_EXECUTED', 'real_data' => 'NOT_EXECUTED',
], JSON_THROW_ON_ERROR), "\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
