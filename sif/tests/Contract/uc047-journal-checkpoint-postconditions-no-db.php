<?php

declare(strict_types=1);

// The real UC-047 journal, with an in-memory PDO used only for behavioral tests.
// No mysql, fiscally relevant producer, flags or environment connections.
require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Repository/LegacySummaryProjectionJournal.php';
require dirname(__DIR__) . '/Support/Uc047JournalPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;

$passed = 0;
$failed = 0;
function uc047CheckpointCheck(bool $condition, string $name): void
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "[PASS] {$name}\n"; }
    else { $failed++; fwrite(STDERR, "[FAIL] {$name}\n"); }
}
function uc047CheckpointReject(callable $action, string $name): void
{
    try {
        $action();
        uc047CheckpointCheck(false, $name . ' accepted a silent write');
    } catch (SifException $error) {
        uc047CheckpointCheck($error->getCode() === 409, $name . ' rejected with 409');
    }
}
$journal = new LegacySummaryProjectionJournal();
$payload = [
    'version' => 2,
    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
    'uuid_payment' => null,
    'num_visible' => 'A2026/7',
    'estat_cobrament' => 'PAID',
    'revision' => 1,
    'snapshot_hash' => hash('sha256', json_encode(['A2026/7', 'PAID'], JSON_THROW_ON_ERROR)),
    'relations' => [
        ['source_type' => 'INSCRIPCIO', 'source_id' => 11, 'factura_relacionada' => 100],
        ['source_type' => 'INSCRIPCIO', 'source_id' => 12, 'factura_relacionada' => 100],
    ],
];
$outcomes = [
    ['source_type' => 'INSCRIPCIO', 'source_id' => 11, 'result' => 'UPDATED'],
    ['source_type' => 'INSCRIPCIO', 'source_id' => 12, 'result' => 'ALREADY_SYNCED'],
];
$newAttempt = static function () use ($journal, $payload): array {
    $db = new Uc047JournalPdo();
    $key = $journal->beginAttempt($db, $payload);
    return [$db, $key];
};

// Nominal checkpoint and idempotent repeat with the same durable payload.
[$okDb, $okKey] = $newAttempt();
$journal->finish($okDb, $okKey, 'VERIFIED', $outcomes, null);
uc047CheckpointCheck($okDb->projections[$okKey]['STATUS'] === 'VERIFIED'
    && array_column($okDb->items, 'RESULT') === ['UPDATED', 'ALREADY_SYNCED'],
    'Successful terminal checkpoint verifies parent and all sources');
uc047CheckpointCheck(count($okDb->events) === 2
    && $okDb->events[1]['action'] === 'VERIFIED',
    'Only verified source checkpoints produce VERIFIED event');

// A silent successful execute() for an item must not publish VERIFIED.
[$itemDb, $itemKey] = $newAttempt();
$itemDb->dropItemCheckpointUpdate = true;
uc047CheckpointReject(static fn () => $journal->finish($itemDb, $itemKey, 'VERIFIED', $outcomes, null),
    'Silent missing item update');
uc047CheckpointCheck($itemDb->projections[$itemKey]['STATUS'] === 'PENDING'
    && array_column($itemDb->items, 'RESULT') === ['PENDING', 'PENDING']
    && count($itemDb->events) === 1,
    'Item checkpoint postcondition failure rolls back SIF journal transaction');
$itemDb->dropItemCheckpointUpdate = false;
$journal->finish($itemDb, $itemKey, 'VERIFIED', $outcomes, null);
uc047CheckpointCheck($itemDb->projections[$itemKey]['STATUS'] === 'VERIFIED',
    'Technical retry can verify original immutable attempt');

// A silently skipped parent checkpoint must not be saved as a VERIFIED event.
[$headerDb, $headerKey] = $newAttempt();
$headerDb->dropHeaderCheckpointUpdate = true;
uc047CheckpointReject(static fn () => $journal->finish($headerDb, $headerKey, 'VERIFIED', $outcomes, null),
    'Silent missing parent update');
uc047CheckpointCheck($headerDb->projections[$headerKey]['STATUS'] === 'PENDING'
    && array_column($headerDb->items, 'RESULT') === ['PENDING', 'PENDING']
    && count($headerDb->events) === 1,
    'Parent checkpoint failure rolls back item updates and terminal event');
$headerDb->dropHeaderCheckpointUpdate = false;
$journal->finish($headerDb, $headerKey, 'VERIFIED', $outcomes, null);
uc047CheckpointCheck($headerDb->projections[$headerKey]['STATUS'] === 'VERIFIED',
    'Retry repairs parent checkpoint before recording VERIFIED');

// Failure records retain their exact error code and source outcomes.
[$retryDb, $retryKey] = $newAttempt();
$retry = [
    ['source_type' => 'INSCRIPCIO', 'source_id' => 11, 'result' => 'RETRY'],
    ['source_type' => 'INSCRIPCIO', 'source_id' => 12, 'result' => 'RETRY'],
];
$journal->finish($retryDb, $retryKey, 'RETRY', $retry, 'DEPENDENCY_UNAVAILABLE');
uc047CheckpointCheck($retryDb->projections[$retryKey]['LAST_ERROR_CODE'] === 'DEPENDENCY_UNAVAILABLE'
    && $retryDb->items[$retryKey . ':INSCRIPCIO:11']['LAST_ERROR_CODE'] === 'DEPENDENCY_UNAVAILABLE',
    'Retry status and exact error code are persisted on parent and items');

echo "UC-047 journal checkpoint postconditions: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
