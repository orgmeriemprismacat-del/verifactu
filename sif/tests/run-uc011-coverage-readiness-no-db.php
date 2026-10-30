<?php

declare(strict_types=1);

// UC-011 canonical claim preflight readiness, pure checks, no PDO/MySQL.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$ready = [
    'ok' => true, 'read_only' => true, 'schema_state' => 'APPLIED',
    'already_applied' => true, 'blocking_count' => 0,
    'blocking_group_counts' => array_fill_keys([
        'invalid_source_id', 'invalid_relation_type',
        'noncanonical_historical_relation_tokens',
        'noncanonical_historical_line_tokens',
        'historical_line_source_mismatch_present',
        'historical_r_without_lineage_present',
        'historical_r_lineage_inconsistent_present',
        'nonhistorical_target', 'historic_invoice_missing_legacy_origin',
        'duplicate_relation_rows', 'origin_multiple_invoices',
        'invoice_multiple_origins', 'idempotency_multiple_origins',
        'unclaimed_legacy_sources', 'claim_relation_or_payload_mismatch',
    ], 0),
];
$pass = 0; $failed = [];
$check = static function (string $name, array $state, bool $expected) use (&$pass, &$failed): void {
    if (HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($state) === $expected) {
        $pass++;
    } else {
        $failed[] = $name;
    }
};

$check('applied-and-fully-matched', $ready, true);
foreach (['historical_line_source_mismatch_present',
    'historical_r_without_lineage_present',
    'historical_r_lineage_inconsistent_present',
    'claim_relation_or_payload_mismatch'] as $omitted) {
    $incomplete = $ready;
    unset($incomplete['blocking_group_counts'][$omitted]);
    $check('missing-canonical-blocker-' . $omitted, $incomplete, false);
}
foreach ([
    ['schema_state' => 'PARTIAL_TABLE_WITHOUT_LEDGER'],
    ['schema_state' => 'NOT_APPLIED'],
    ['schema_state' => 'LEDGER_HASH_MISMATCH'],
    ['schema_state' => 'LEDGER_WITHOUT_TABLE'],
    ['schema_state' => 'MISSING_MIGRATION_LEDGER'],
    ['schema_state' => 'MISSING_MIGRATION_FILE'],
    ['already_applied' => false],
    ['read_only' => false],
    ['ok' => false],
    ['blocking_count' => 1],
    ['blocking_count' => '0'],
    ['blocking_count' => null],
    ['blocking_group_counts' => []],
    ['blocking_group_counts' => ['orphan' => 1]],
    ['blocking_group_counts' => ['orphan' => '0']],
    ['blocking_group_counts' => ['orphan' => -1]],
] as $i => $mutation) {
    $check('reject-partial-or-inconsistent-' . $i, array_replace($ready, $mutation), false);
}
echo json_encode([
    'suite'=>'uc011-historical-coverage-readiness',
    'passed'=>$pass,'failed'=>count($failed),'failures'=>$failed,
    'mysql'=>'NOT_EXECUTED','real_database_mutations'=>false,
], JSON_THROW_ON_ERROR), "\n";
exit($failed === [] && $pass === 21 ? 0 : 1);
