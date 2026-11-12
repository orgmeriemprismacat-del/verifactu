<?php

declare(strict_types=1);

/**
 * Source-only guard of the V4 read-only SQL diagnostic. No PDO or network.
 * This is NOT a MySQL 8 syntax check or an execution-history audit.
 */
$root = dirname(__DIR__);
$sqlPath = $root . '/database/diagnostics/2026_11_12_aeat_migration_reconciliation_v4_readonly.sql';
$csvPath = dirname($root) . '/documentacio/07-operacio-i-desplegaments/'
    . 'PAY-DEV-AEAT-MIGRATION-DRIFT-V3-85-FILES-2026-11-12.csv';
$sql = file_get_contents($sqlPath);
$csv = fopen($csvPath, 'rb');
if (!is_string($sql) || $csv === false) {
    throw new RuntimeException('V4_SQL_OR_V3_CSV_UNAVAILABLE');
}
$headers = fgetcsv($csv);
$v3 = [];
while (($row = fgetcsv($csv)) !== false) {
    if (count($row) !== count($headers)) {
        throw new RuntimeException('V3_CSV_MALFORMED');
    }
    $v3[] = array_combine($headers, $row);
}
fclose($csv);

if (preg_match_all('/JSON_TABLE\(\x27([^\x27]+)\x27,\s*\x27\$\[\*\]\x27/s',
    $sql, $matches) !== 3) {
    throw new RuntimeException('V4_JSON_TABLE_BLOCKS_NOT_FOUND');
}
$blocks = array_map(
    static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR),
    $matches[1]
);
$files = $blocks[0];
$objects = $blocks[1];
$triggers = $blocks[2];

$sourceNames = array_column($v3, 'migration_file');
$manifestNames = array_column($files, 'f');
sort($sourceNames, SORT_STRING);
sort($manifestNames, SORT_STRING);
$kinds = array_count_values(array_column($objects, 'k'));
$checks = [
    '85_exact_V3_migrations' => count($files) === 85 && $manifestNames === $sourceNames,
    '13_known_replay_collisions' => count(array_filter($files,
        static fn (array $f): bool => $f['r'] === 'true')) === 13,
    '2_dynamic_SQL_files' => count(array_filter($files,
        static fn (array $f): bool => $f['d'] === 'true')) === 2,
    '82_tables_28_columns_19_named_objects' => count($objects) === 129
        && ($kinds['TABLE'] ?? 0) === 82 && ($kinds['COLUMN'] ?? 0) === 28
        && ($kinds['INDEX'] ?? 0) + ($kinds['FK'] ?? 0) + ($kinds['CHECK'] ?? 0) === 19,
    '16_distinct_triggers' => count($triggers) === 16
        && count(array_unique(array_column($triggers, 'n'))) === 16,
    'database_scope' => substr_count($sql, "WHERE DATABASE()='sif_dev'") === 3
        && str_contains($sql, "'TARGET_OK'") && str_contains($sql, "'WRONG_SCHEMA_STOP'"),
];
$withoutComments = preg_replace('/--[^\n]*/', '', $sql);
$withoutLiterals = is_string($withoutComments)
    ? preg_replace('/\x27(?:\x27\x27|[^\x27])*\x27/s', "''", $withoutComments) : null;
if (!is_string($withoutLiterals)) {
    throw new RuntimeException('V4_SQL_SOURCE_UNREADABLE');
}
preg_match_all('/(?:^|;)\s*([A-Z_]+)\b/im', $withoutLiterals, $statements);
$checks['four_SELECT_only_top_level_statements'] =
    count($statements[1]) === 4
    && array_unique(array_map('strtoupper', $statements[1])) === ['SELECT'];
$checks['no_write_statements'] =
    preg_match('/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|CREATE|TRUNCATE|GRANT|REVOKE|REPLACE|SET|EXECUTE|PREPARE)\b/i',
        $withoutLiterals) === 0;

foreach ($checks as $name => $passed) {
    if (!$passed) {
        fwrite(STDERR, "V4 source check FAIL: {$name}\n");
        exit(1);
    }
}
echo 'AEAT V4 source-only: ' . count($checks) . " PASS, 0 FAIL; NO MYSQL EXECUTED\n";
