<?php

declare(strict_types=1);

// php sif/tests/run-uc011-target-reconciliation-no-db.php
// Synthetic, offline, no PDO, no real financial or personal records.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceTargetReconciliationIndex;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$legacy = [
    'id' => 9123, 'num' => 'A2024/000123',
    'tipus' => 'A', 'any' => 2024, 'ordre' => 123,
    'cif' => 'PRIVATE-NIF', 'rao' => 'PRIVATE-CUSTOMER',
];
$sif = [
    'UUID_FACTURA' => 'sif-uuid-test', 'IDEMPOTENCY_KEY' => 'historic-test',
    'NUM_VISIBLE' => 'A2024/123', 'TIPUS_SERIE' => 'A', 'ANY_FACT' => 2024, 'NUM_SEQ' => 123,
    'ESTAT_FACTURA' => 'HISTORICAL', 'ESTAT_AEAT' => 'NO_VERIFACTU', 'SOURCE_CHANNEL' => 'MIGRACIO',
];
$claim = [
    'SOURCE_TYPE' => 'HISTORIC_WEB_FACTURES', 'SOURCE_ID' => 9123,
    'UUID_FACTURA' => 'sif-uuid-test', 'IDEMPOTENCY_KEY' => 'historic-test',
];
$relation = [
    'SOURCE_TYPE' => 'HISTORIC_WEB_FACTURES', 'SOURCE_ID' => 9123,
    'RELATION_TYPE' => 'HISTORIC_LINK', 'UUID_FACTURA' => 'sif-uuid-test',
];
$passed = 0;
$failed = 0;
$run = static function (string $label, callable $test) use (&$passed, &$failed): void {
    try {
        $test();
        $passed++;
        echo "PASS {$label}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL {$label}: {$e->getMessage()}\n";
    }
};
$inspect = static fn (array $l, array $s, array $c, array $r): array =>
    (new HistoricalInvoiceTargetReconciliationIndex())->inspect($l, $s, $c, $r);
$expect = static function (string $code, array $result): void {
    if (($result['items'][0]['status'] ?? null) !== $code
        || ($result['items'][0]['eligible_for_import'] ?? null) !== false
        || $result['read_only'] !== true || $result['ready_for_import'] !== false
        || $result['fully_reconciled'] !== false
    ) {
        throw new RuntimeException('Unexpected status/authorization');
    }
};
$base = static fn (): array => [[$legacy], [$sif], [$claim], [$relation]];

$run('matched-is-still-review-only', static function () use ($base, $inspect, $expect): void {
    $r = $inspect(...$base());
    $expect('LINKED_REQUIRES_MATERIAL_REVIEW', $r);
    if ($r['sif_only_rows'] !== 0) { throw new RuntimeException('Wrong SIF-only count'); }
});
$run('legacy-not-present-in-sif', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[1] = []; $a[2] = []; $a[3] = [];
    $expect('NOT_PRESENT_IN_SIF_DOCUMENT_REVIEW', $inspect(...$a));
});
$run('claim-without-number', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[1] = [];
    $expect('LEGACY_ORIGIN_TARGET_MISSING_OR_DUPLICATED', $inspect(...$a));
});
$run('number-collision-without-claim', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[2] = [];
    $expect('LEGACY_CLAIM_BACKFILL_REQUIRED', $inspect(...$a));
});
$run('claim-wrong-uuid', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[2][0]['UUID_FACTURA'] = 'other';
    $expect('LEGACY_CLAIM_MISSING_OR_CONFLICT', $inspect(...$a));
});
$run('claim-wrong-idempotency', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[2][0]['IDEMPOTENCY_KEY'] = 'other';
    $expect('LEGACY_CLAIM_MISSING_OR_CONFLICT', $inspect(...$a));
});
$run('relation-missing', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[3] = [];
    $expect('LEGACY_CLAIM_WITHOUT_ORIGIN_RELATION', $inspect(...$a));
});
$run('relation-wrong-uuid', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[3][0]['UUID_FACTURA'] = 'other';
    $expect('LEGACY_ORIGIN_TARGET_MISSING_OR_DUPLICATED', $inspect(...$a));
});
$run('relation-duplicate', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[3][] = $a[3][0];
    $expect('LEGACY_ORIGIN_RELATION_MISSING_OR_CONFLICT', $inspect(...$a));
});
$run('sif-duplicate-number', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[1][] = array_replace($a[1][0], ['UUID_FACTURA' => 'second']);
    $expect('DUPLICATE_SIF_NUMBER', $inspect(...$a));
});
$run('sif-nonhistorical-collision', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[1][0]['ESTAT_AEAT'] = 'PENDING';
    $expect('SIF_NONHISTORICAL_ORIGIN_CONFLICT', $inspect(...$a));
});
$run('sif-number-components-drift', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[1][0]['NUM_SEQ'] = 124;
    $expect('SIF_NUMBER_COMPONENT_MISMATCH', $inspect(...$a));
});
$run('legacy-number-components-drift', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[0][0]['ordre'] = 124;
    $expect('LINKED_LEGACY_NUMBER_ANOMALY_REVIEW', $inspect(...$a));
});
$run('duplicate-legacy-id', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[0][] = $a[0][0];
    $expect('DUPLICATE_LEGACY_ID', $inspect(...$a));
});
$run('invalid-overflow-document-number', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[0][0]['num'] = 'A2024/2147483648';
    $expect('LINKED_NONCANONICAL_ORIGINAL_NUMBER_REVIEW', $inspect(...$a));
});
$run('invalid-negative-legacy-id', static function () use ($base, $inspect, $expect): void {
    $a = $base(); $a[0][0]['id'] = -9123;
    $expect('INVALID_LEGACY_ID', $inspect(...$a));
});
$run('sif-only-and-invalid-sif-numbers', static function () use ($base, $inspect): void {
    $a = $base();
    $a[1][] = array_replace($a[1][0], [
        'UUID_FACTURA' => 'synthetic-uuid-other-1',
        'NUM_VISIBLE' => 'A2023/10',
        'TIPUS_SERIE' => 'A', 'ANY_FACT' => 2023, 'NUM_SEQ' => 10,
    ]);
    $a[1][] = array_replace($a[1][0], [
        'UUID_FACTURA' => 'synthetic-uuid-other-2', 'NUM_VISIBLE' => 'INVALID',
    ]);
    $r = $inspect(...$a);
    if ($r['sif_only_rows'] !== 2
        || $r['sif_only_rows_number_based'] !== 1
        || $r['invalid_sif_numbers'] !== 1) {
        throw new RuntimeException('Unexpected SIF-only/invalid counts');
    }
});
$run('does-not-expose-private-data', static function () use ($base, $inspect): void {
    $r = json_encode($inspect(...$base()), JSON_THROW_ON_ERROR);
    if (str_contains($r, 'PRIVATE-NIF') || str_contains($r, 'PRIVATE-CUSTOMER')
        || str_contains($r, 'sif-uuid-test') || str_contains($r, 'historic-test')
    ) {
        throw new RuntimeException('Sensitive material leaked');
    }
});
$run('rejects-invalid-row-shape', static function () use ($inspect): void {
    try { $inspect([['bad', 'shape']], [], [], []); }
    catch (InvalidArgumentException) { return; }
    throw new RuntimeException('Unexpected row acceptance');
});

echo json_encode(['suite' => 'uc011-target-reconciliation', 'passed' => $passed,
    'failed' => $failed, 'real_db' => 'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
