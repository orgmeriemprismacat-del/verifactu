<?php

declare(strict_types=1);

/**
 * UC-052: read-only inspection of a single Redsys order's callback jobs.
 * This is NOT a replay, reconciliation, confirmation or financial health gate.
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$usage = "Usage: php sif/scripts/inspect-redsys-callback-queue.php --ds-order=ORDER\n";
if (count($argv) !== 2
    || preg_match('/^--ds-order=([A-Za-z0-9]{4,40})$/D', (string) $argv[1], $matches) !== 1
) {
    fwrite(STDERR, $usage);
    exit(1);
}

$dsOrder = $matches[1];

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysCallbackQueueClock;

$result = [
    'ok' => false,
    'read_only' => true,
    'settlement_verified' => false,
    'stale_after_minutes' => 15,
    'environment' => null,
    'ds_order' => $dsOrder,
    'found' => false,
    'count' => 0,
    'truncated' => false,
    'jobs' => [],
];

try {
    require dirname(__DIR__) . '/src/autoload.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
    $result['environment'] = (string) ($config['env'] ?? 'local');
    $db = ConnectionFactory::make($config);
    \Prisma\Sif\Service\PaymentCliReportAudit::start($db, $config, 'inspect-redsys-callback-queue', 'EXPORT');

    // Exact, case-sensitive order match, as in the production worker.
    // Only whitelisted metadata is selected: never return signed callbacks,
    // immutable snapshots, raw error messages, payment details or credentials.
    $statement = $db->prepare(
        'SELECT q.UUID_JOB, q.UUID_INTENT, i.SOURCE_TYPE, q.STATUS, q.ATTEMPTS,
                q.AVAILABLE_AT, q.LOCKED_AT,
                CASE WHEN q.STATUS = \'PROCESSING\' AND q.LOCKED_AT IS NOT NULL
                           AND q.LOCKED_AT < ?
                     THEN 1 ELSE 0 END AS STALE_PROCESSING_CANDIDATE,
                CASE WHEN LENGTH(TRIM(q.LOCKED_BY)) > 0 THEN 1 ELSE 0 END AS HAS_OWNER,
                CASE WHEN LENGTH(TRIM(q.LAST_ERROR)) > 0 THEN 1 ELSE 0 END AS HAS_ERROR,
                q.UUID_FACTURA, q.UUID_PAYMENT, q.PROCESSED_AT, q.CREATED_AT
         FROM redsys_callback_queue q
         JOIN redsys_notifications n ON n.ID = q.NOTIFICATION_ID
         JOIN redsys_payment_intent i ON i.UUID_INTENT = q.UUID_INTENT
         WHERE n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?
         ORDER BY q.ID DESC LIMIT 51'
    );
    // Match the connection's CURRENT_TIMESTAMP backing LOCKED_AT.
    $staleThreshold = RedsysCallbackQueueClock::now($db)->modify('-15 minutes')->format('Y-m-d H:i:s');
    $statement->execute([$staleThreshold, $dsOrder, $dsOrder]);
    $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
    $result['truncated'] = count($rows) > 50;

    foreach (array_slice($rows, 0, 50) as $row) {
        $status = (string) ($row['STATUS'] ?? '');
        $invoice = trim((string) ($row['UUID_FACTURA'] ?? ''));
        $payment = trim((string) ($row['UUID_PAYMENT'] ?? ''));
        $hasOwner = (int) ($row['HAS_OWNER'] ?? 0) === 1;
        $lockedAt = $row['LOCKED_AT'] ?? null;
        // Observation only: a stale timestamp never authorizes stealing a live DS_ORDER lock.
        $staleProcessingCandidate = $status === 'PROCESSING'
            && (int) ($row['STALE_PROCESSING_CANDIDATE'] ?? 0) === 1;
        $result['jobs'][] = [
            'uuid_job' => (string) ($row['UUID_JOB'] ?? ''),
            'uuid_intent' => (string) ($row['UUID_INTENT'] ?? ''),
            'source_type' => (string) ($row['SOURCE_TYPE'] ?? ''),
            'status' => $status,
            'attempts' => (int) ($row['ATTEMPTS'] ?? 0),
            'available_at' => $row['AVAILABLE_AT'] ?? null,
            'locked_at' => $lockedAt,
            'has_owner' => $hasOwner,
            'stale_processing_candidate' => $staleProcessingCandidate,
            'has_error' => (int) ($row['HAS_ERROR'] ?? 0) === 1,
            'uuid_factura' => $invoice === '' ? null : $invoice,
            'uuid_payment' => $payment === '' ? null : $payment,
            'processed_at' => $row['PROCESSED_AT'] ?? null,
            'created_at' => $row['CREATED_AT'] ?? null,
            'requires_review' => $status === 'INCIDENT'
                || $staleProcessingCandidate
                || ($status === 'PROCESSING' && ($lockedAt === null || !$hasOwner))
                || ($status === 'PROCESSED' && ($invoice === '' || $payment === '')),
        ];
    }

    $result['count'] = count($result['jobs']);
    $result['found'] = $result['count'] > 0;
    $result['ok'] = true; // Query succeeded; it does NOT mean payment succeeded.
} catch (\Throwable $exception) {
    $result['error'] = 'REDSYS_CALLBACK_QUEUE_INSPECTION_FAILED';
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($result['ok'] ? 0 : 1);
