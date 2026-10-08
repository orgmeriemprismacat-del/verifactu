<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = (string) ($config['env'] ?? 'local');
    $graceSeconds = max(
        60,
        min(3600, (int) (getenv('SIF_DOCUMENT_WORKER_HEALTH_GRACE_SECONDS') ?: 300))
    );
    $leaseSeconds = max(
        60,
        min(7200, (int) (getenv('SIF_DOCUMENT_WORKER_LEASE_SECONDS') ?: 900))
    );

    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
    $pendingBefore = $now->modify('-' . $graceSeconds . ' seconds')
        ->format('Y-m-d H:i:s.u');
    $staleBefore = $now->modify('-' . $leaseSeconds . ' seconds')
        ->format('Y-m-d H:i:s.u');

    $db = ConnectionFactory::make($config);

    $counts = [
        'total' => scalar($db, 'SELECT COUNT(*) FROM document_job'),
        'pending_over_grace' => scalar(
            $db,
            "SELECT COUNT(*)
             FROM document_job
             WHERE STATUS = 'PENDING'
               AND CREATED_AT <= ?",
            [$pendingBefore]
        ),
        'retry_due_over_grace' => scalar(
            $db,
            "SELECT COUNT(*)
             FROM document_job
             WHERE STATUS = 'RETRY'
               AND NEXT_ATTEMPT_AT IS NOT NULL
               AND NEXT_ATTEMPT_AT <= ?",
            [$pendingBefore]
        ),
        'processing_stale' => scalar(
            $db,
            "SELECT COUNT(*)
             FROM document_job
             WHERE STATUS = 'PROCESSING'
               AND LOCKED_AT IS NOT NULL
               AND LOCKED_AT <= ?",
            [$staleBefore]
        ),
        'terminal_error' => scalar(
            $db,
            "SELECT COUNT(*)
             FROM document_job
             WHERE STATUS = 'ERROR'"
        ),
        'completed' => scalar(
            $db,
            "SELECT COUNT(*)
             FROM document_job
             WHERE STATUS = 'COMPLETED'"
        ),
    ];

    $latestCompleted = value(
        $db,
        "SELECT MAX(FINISHED_AT)
         FROM document_job
         WHERE STATUS = 'COMPLETED'"
    );

    $oldestBlocked = rows(
        $db,
        "SELECT UUID_JOB, UUID_FACTURA, DOCUMENT_TYPE, GENERATOR_VERSION,
                STATUS, ATTEMPTS, MAX_ATTEMPTS, CREATED_AT, NEXT_ATTEMPT_AT,
                LOCKED_AT, FINISHED_AT, LAST_ERROR
         FROM document_job
         WHERE (STATUS = 'PENDING' AND CREATED_AT <= ?)
            OR (STATUS = 'RETRY' AND NEXT_ATTEMPT_AT IS NOT NULL AND NEXT_ATTEMPT_AT <= ?)
            OR (STATUS = 'PROCESSING' AND LOCKED_AT IS NOT NULL AND LOCKED_AT <= ?)
            OR STATUS = 'ERROR'
         ORDER BY CREATED_AT ASC, ID ASC
         LIMIT 20",
        [$pendingBefore, $pendingBefore, $staleBefore]
    );

    $attention = $counts['pending_over_grace'] > 0
        || $counts['retry_due_over_grace'] > 0
        || $counts['processing_stale'] > 0
        || $counts['terminal_error'] > 0;

    $decision = $attention
        ? 'ATTENTION_REQUIRED'
        : ($counts['total'] === 0 ? 'NO_DOCUMENT_JOBS_OBSERVED' : 'HEALTHY_OR_IDLE');

    echo json_encode([
        'ok' => !$attention,
        'scope' => 'DOCUMENT_WORKER_HEALTH_READ_ONLY',
        'environment' => $env,
        'decision' => $decision,
        'grace_seconds' => $graceSeconds,
        'lease_seconds' => $leaseSeconds,
        'checked_at' => $now->format(DATE_ATOM),
        'counts' => $counts,
        'latest_completed_at' => $latestCompleted,
        'blocked_jobs' => $oldestBlocked,
        'scheduler_verified' => false,
        'note' => 'This audit infers worker health from document_job state; it does not prove a cron/systemd scheduler is installed.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;

    exit($attention ? 2 : 0);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'scope' => 'DOCUMENT_WORKER_HEALTH_READ_ONLY',
        'error' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function scalar(PDO $db, string $sql, array $params = []): int
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

function value(PDO $db, string $sql, array $params = []): mixed
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $value = $stmt->fetchColumn();

    return $value === false ? null : $value;
}

function rows(PDO $db, string $sql, array $params = []): array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return is_array($rows) ? $rows : [];
}
