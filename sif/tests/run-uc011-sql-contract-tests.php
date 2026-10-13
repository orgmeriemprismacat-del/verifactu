<?php

declare(strict_types=1);

// UC-011 static SQL contract. No database connection, DDL or data mutation.
// Passing this test does not prove that MySQL accepts the migration.
$path = dirname(__DIR__) . '/database/migrations/'
    . '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
$sql = is_file($path) ? file_get_contents($path) : false;
if (!is_string($sql)) {
    fwrite(STDERR, "[FAIL] UC-011 migration SQL file missing\n");
    exit(1);
}

// Exclude comments so explanatory text cannot trigger false positives.
$statements = preg_replace('/--[^\r\n]*/', '', $sql);
if (!is_string($statements)) {
    fwrite(STDERR, "[FAIL] Cannot inspect UC-011 migration SQL\n");
    exit(1);
}

$checks = [
    'unique legacy source' => str_contains($statements,
        'UNIQUE KEY uq_historical_invoice_legacy_source (SOURCE_TYPE, SOURCE_ID)'),
    'unique target UUID' => str_contains($statements,
        'UNIQUE KEY uq_historical_invoice_legacy_uuid (UUID_FACTURA)'),
    'unique idempotency key' => str_contains($statements,
        'UNIQUE KEY uq_historical_invoice_legacy_idempotency (IDEMPOTENCY_KEY)'),
    'reject nonpositive source IDs' => str_contains($statements, 'CHECK (SOURCE_ID > 0)'),
    'retain orphan invoice references' => str_contains($statements, 'LEFT JOIN factura AS f'),
    'do not skip NULL source IDs' => !str_contains($statements, 'fr.SOURCE_ID IS NOT NULL'),
    'do not deduplicate silently' => preg_match('/SELECT\s+DISTINCT\b/i', $statements) !== 1,
    'do not ignore duplicate inserts' => preg_match('/INSERT\s+IGNORE\b/i', $statements) !== 1,
];

foreach ($checks as $name => $passed) {
    echo $passed ? '[PASS] ' : '[FAIL] ', $name, PHP_EOL;
}
$passed = count(array_filter($checks));
echo "UC-011 SQL contract: {$passed}/", count($checks), " passed\n";
exit($passed === count($checks) ? 0 : 1);
