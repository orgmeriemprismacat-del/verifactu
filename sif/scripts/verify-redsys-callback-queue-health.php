<?php

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysCallbackQueueClock;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$staleAfterMinutes = 15;
$seenOption = false;
$usage = "Usage: php sif/scripts/verify-redsys-callback-queue-health.php "
    . "[--stale-after-minutes=15]\n";

foreach (array_slice($argv, 1) as $argument) {
    if ($seenOption || !str_starts_with($argument, '--stale-after-minutes=')) {
        fwrite(STDERR, $usage);
        exit(1);
    }

    $rawMinutes = substr($argument, strlen('--stale-after-minutes='));
    // Reject silent integer casts (15junk, 1.5, +15), leading zeros and overflow.
    if (preg_match('/^[1-9][0-9]{0,3}$/D', $rawMinutes) !== 1
        || (int) $rawMinutes > 1440
    ) {
        fwrite(STDERR, $usage);
        exit(1);
    }

    $staleAfterMinutes = (int) $rawMinutes;
    $seenOption = true;
}

$result = [
    'ok' => false,
    'read_only' => true,
    'environment' => null,
    'stale_after_minutes' => $staleAfterMinutes,
    'status_counts' => [],
    'due_backlog' => 0,
    'oldest_due_seconds' => 0,
    'stale_processing' => 0,
    'processing_without_owner' => 0,
    'processed_without_invoice_or_payment' => 0,
    'incidents' => 0,
];

try {
    // Both bootstrap and private configuration may throw; never print their messages.
    require dirname(__DIR__) . '/src/autoload.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
    $result['environment'] = (string) ($config['env'] ?? 'local');
    $db = ConnectionFactory::make($config);

    $stmt = $db->query(
        'SELECT STATUS, COUNT(*) AS TOTAL
         FROM redsys_callback_queue
         GROUP BY STATUS
         ORDER BY STATUS'
    );
    foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
        $result['status_counts'][(string) $row['STATUS']] = (int) $row['TOTAL'];
    }

    // All callback queue DATETIME fields use the SIF MySQL session wall clock.
    $now = RedsysCallbackQueueClock::now($db);
    $staleThreshold = $now->modify("-{$staleAfterMinutes} minutes")
        ->format('Y-m-d H:i:s');

    $stmt = $db->prepare(
        "SELECT COUNT(*)
         FROM redsys_callback_queue
         WHERE STATUS = 'PROCESSING'
           AND LOCKED_AT IS NOT NULL
           AND LOCKED_AT < ?"
    );
    $stmt->execute([$staleThreshold]);
    $result['stale_processing'] = (int) $stmt->fetchColumn();

    $result['processing_without_owner'] = (int) $db->query(
        "SELECT COUNT(*)
         FROM redsys_callback_queue
         WHERE STATUS = 'PROCESSING'
           AND (LOCKED_AT IS NULL OR LOCKED_BY IS NULL OR TRIM(LOCKED_BY) = '')"
    )->fetchColumn();

    $result['processed_without_invoice_or_payment'] = (int) $db->query(
        "SELECT COUNT(*)
         FROM redsys_callback_queue
         WHERE STATUS = 'PROCESSED'
           AND (
               UUID_FACTURA IS NULL OR UUID_FACTURA = ''
               OR UUID_PAYMENT IS NULL OR UUID_PAYMENT = ''
           )"
    )->fetchColumn();

    $stmt = $db->prepare(
        "SELECT COUNT(*)
         FROM redsys_callback_queue
         WHERE STATUS IN ('QUEUED', 'RETRY')
           AND AVAILABLE_AT <= ?"
    );
    $stmt->execute([$now->format('Y-m-d H:i:s')]);
    $result['due_backlog'] = (int) $stmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT COALESCE(
             TIMESTAMPDIFF(
                 SECOND,
                 MIN(AVAILABLE_AT),
                 ?
             ),
             0
         )
         FROM redsys_callback_queue
         WHERE STATUS IN ('QUEUED', 'RETRY')
           AND AVAILABLE_AT <= ?"
    );
    $timestamp = $now->format('Y-m-d H:i:s');
    $stmt->execute([$timestamp, $timestamp]);
    $result['oldest_due_seconds'] = max(0, (int) $stmt->fetchColumn());

    $result['incidents'] = (int) ($result['status_counts']['INCIDENT'] ?? 0);
    $result['ok'] =
        $result['stale_processing'] === 0
        && $result['processing_without_owner'] === 0
        && $result['processed_without_invoice_or_payment'] === 0;
} catch (\Throwable $exception) {
    $result['error'] = 'REDSYS_CALLBACK_QUEUE_HEALTH_CHECK_FAILED';
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($result['ok'] ? 0 : 1);
