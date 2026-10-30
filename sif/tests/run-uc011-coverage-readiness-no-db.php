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
    'blocking_group_counts' => [
        'duplicate_relation_rows' => 0,
        'origin_multiple_invoices' => 0,
        'unclaimed_legacy_sources' => 0,
        'claim_relation_or_payload_mismatch' => 0,
    ],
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
exit($failed === [] && $pass === 17 ? 0 : 1);
