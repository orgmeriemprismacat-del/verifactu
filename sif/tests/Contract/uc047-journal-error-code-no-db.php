<?php

declare(strict_types=1);

// Verify the real journal rejects malformed audit codes before a SQL
// transaction; no MySQL or payment processor is instantiated.
require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Repository/LegacySummaryProjectionJournal.php';
require dirname(__DIR__) . '/Support/Uc047JournalPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;

$journal = new LegacySummaryProjectionJournal();
$passed = 0;
$failed = 0;
function uc047CodeCheck(bool $valid, string $case): void
{
    global $passed, $failed;
    if ($valid) {
        $passed++;
        echo "[PASS] {$case}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$case}\n");
    }
}

$invalid = [
    ['VERIFIED', 'SUMMARY_CONFLICT', 'verified with error'],
    ['RETRY', null, 'retry without error'],
    ['REVIEW_REQUIRED', null, 'review without error'],
    ['RETRY', '', 'empty error'],
    ['REVIEW_REQUIRED', 'lowercase_code', 'lowercase error'],
    ['RETRY', ' INVALID', 'leading whitespace'],
    ['RETRY', "BAD\nCODE", 'control character'],
    ['REVIEW_REQUIRED', str_repeat('A', 41), 'code exceeds VARCHAR(40)'],
];
foreach ($invalid as [$status, $errorCode, $label]) {
    $db = new Uc047JournalPdo();
    $rejected = false;
    try {
        $journal->finish($db, str_repeat('a', 64), $status, [], $errorCode);
    } catch (SifException $e) {
        $rejected = $e->getCode() === 422;
    }
    uc047CodeCheck($rejected, $label . ' rejected with 422');
    uc047CodeCheck(!$db->inTransaction() && $db->events === []
        && $db->projections === [] && $db->items === [],
        $label . ' no SIF writes');
}

$payload = [
    'version' => 2,
    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
    'uuid_payment' => null,
    'num_visible' => 'A2026/7',
    'estat_cobrament' => 'PAID',
    'revision' => 1,
    'snapshot_hash' => hash('sha256', json_encode(['A2026/7', 'PAID'], JSON_THROW_ON_ERROR)),
    'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 11,
        'factura_relacionada' => 100]],
];
foreach ([
    ['VERIFIED', 'UPDATED', null],
    ['RETRY', 'RETRY', 'DEPENDENCY_UNAVAILABLE'],
    ['REVIEW_REQUIRED', 'REVIEW_REQUIRED', 'SUMMARY_CONFLICT'],
    ['RETRY', 'RETRY', str_repeat('A', 40)],
] as [$status, $result, $errorCode]) {
    $db = new Uc047JournalPdo();
    $key = $journal->beginAttempt($db, $payload);
    $outcomes = [['source_type' => 'INSCRIPCIO', 'source_id' => 11, 'result' => $result]];
    $journal->finish($db, $key, $status, $outcomes, $errorCode);
    uc047CodeCheck($db->projections[$key]['STATUS'] === $status
        && ($db->projections[$key]['LAST_ERROR_CODE'] ?? null) === $errorCode
        && end($db->events)['action'] === $status,
        $status . ' with admissible reason persists');
}

echo "UC-047 checkpoint error code preflight: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
