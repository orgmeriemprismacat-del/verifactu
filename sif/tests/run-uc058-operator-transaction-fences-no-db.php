<?php

declare(strict_types=1);

/**
 * UC-058 operator recovery: exercise the real retry/reconciliation services
 * through fake PDO. BEGIN/COMMIT false or throw must NEVER yield success.
 * No MySQL connection, SMTP, HTTP, source payment or fiscal writes.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['production', 'preproduction'], true)) {
    fwrite(STDERR, "UC-058 operator transaction test is CLI-only, DEV/local\n");
    exit(2);
}

require dirname(__DIR__) . '/src/Service/NotificationPreSendRetryService.php';
require dirname(__DIR__) . '/src/Service/NotificationManualAcceptanceReconciliationService.php';

use Prisma\Sif\Service\NotificationPreSendRetryService;
use Prisma\Sif\Service\NotificationManualAcceptanceReconciliationService;

final class Uc058OperatorTxProbePdo extends PDO
{
    public bool $transactionOpen = false;
    public int $begins = 0;
    public int $rollbacks = 0;
    public int $commits = 0;
    public int $statements = 0;
    public array $sql = [];

    public function __construct(
        public string $workflow,
        public string $scenario
    ) {
    }

    public function inTransaction(): bool
    {
        return $this->transactionOpen;
    }

    public function beginTransaction(): bool
    {
        ++$this->begins;
        $this->transactionOpen = true;
        if ($this->scenario === 'begin_false_open') {
            return false;
        }
        if ($this->scenario === 'begin_throw_open') {
            throw new RuntimeException('Simulated unacknowledged BEGIN');
        }
        return true;
    }

    public function commit(): bool
    {
        ++$this->commits;
        $this->transactionOpen = false;
        if ($this->scenario === 'commit_false') {
            return false;
        }
        if ($this->scenario === 'commit_throw') {
            throw new RuntimeException('Simulated uncertain COMMIT');
        }
        return true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbacks;
        $this->transactionOpen = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->transactionOpen) {
            throw new RuntimeException('UC-058 SQL attempted without acknowledged transaction');
        }
        ++$this->statements;
        $this->sql[] = $query;
        return new Uc058OperatorTxProbeStatement($this, $query);
    }
}

final class Uc058OperatorTxProbeStatement extends PDOStatement
{
    public function __construct(
        private Uc058OperatorTxProbePdo $pdo,
        private string $query
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $scenario = $this->pdo->scenario;
        $failures = [
            'retry_status_execute_false' => 'SELECT STATUS FROM notification_outbox',
            'retry_history_execute_false' => 'SELECT COUNT(*) FROM notification_delivery_attempt',
            'retry_audit_execute_false' => 'UPDATE notification_delivery_attempt',
            'retry_reset_execute_false' => 'UPDATE notification_outbox',
            'reconcile_outbox_execute_false' => 'SELECT STATUS FROM notification_outbox',
            'reconcile_attempt_execute_false' => 'AS STALE_FOR_REVIEW',
            'reconcile_update_attempt_execute_false' => 'UPDATE notification_delivery_attempt',
            'reconcile_update_outbox_execute_false' => 'UPDATE notification_outbox',
        ];
        return !isset($failures[$scenario])
            || !str_contains($this->query, $failures[$scenario]);
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->query, 'SELECT STATUS FROM notification_outbox')) {
            return $this->pdo->workflow === 'retry' ? 'FAILED' : 'SENDING';
        }
        if ($this->pdo->workflow === 'retry'
            && str_contains($this->query, 'SELECT COUNT(*) FROM notification_delivery_attempt')) {
            return $this->pdo->scenario === 'retry_history_fetch_false' ? false : 0;
        }
        throw new RuntimeException('Unexpected fake-PDO fetchColumn SQL');
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if ($this->pdo->workflow === 'retry'
            && str_contains($this->query, 'ORDER BY ATTEMPT_NO DESC')) {
            return [
                'UUID_DELIVERY_ATTEMPT' => '12345678-1234-4234-8234-123456789abc',
                'STATUS' => 'FAILED',
                'ERROR_CODE' => 'PRE_SEND_CONFLICT',
            ];
        }
        if ($this->pdo->workflow === 'reconcile'
            && str_contains($this->query, 'AS STALE_FOR_REVIEW')) {
            return [
                'STATUS' => 'SENDING',
                'CHANNEL' => 'SMTP',
                'STALE_FOR_REVIEW' => 1,
            ];
        }
        throw new RuntimeException('Unexpected fake-PDO fetch SQL');
    }

    public function rowCount(): int
    {
        if ($this->pdo->scenario === 'retry_audit_rowcount_zero'
            && str_contains($this->query, 'UPDATE notification_delivery_attempt')) {
            return 0;
        }
        if ($this->pdo->scenario === 'retry_reset_rowcount_zero'
            && str_contains($this->query, 'UPDATE notification_outbox')) {
            return 0;
        }
        if ($this->pdo->scenario === 'reconcile_update_attempt_rowcount_zero'
            && str_contains($this->query, 'UPDATE notification_delivery_attempt')) {
            return 0;
        }
        return 1;
    }
}

$notice = 'b7ba29c2-aae7-43e3-ae59-073912575b15';
$attempt = '12345678-1234-4234-8234-123456789abc';
$assertions = 0;

foreach (['retry', 'reconcile'] as $workflow) {
    $scenarios = [
        'begin_false_open', 'begin_throw_open',
        'commit_false', 'commit_throw', 'success',
    ];
    $scenarios = array_merge($scenarios, $workflow === 'retry' ? [
        'retry_status_execute_false',
        'retry_history_execute_false', 'retry_history_fetch_false',
        'retry_audit_execute_false', 'retry_audit_rowcount_zero',
        'retry_reset_execute_false', 'retry_reset_rowcount_zero',
    ] : [
        'reconcile_outbox_execute_false', 'reconcile_attempt_execute_false',
        'reconcile_update_attempt_execute_false',
        'reconcile_update_attempt_rowcount_zero',
        'reconcile_update_outbox_execute_false',
    ]);
    foreach ($scenarios as $scenario) {
        $db = new Uc058OperatorTxProbePdo($workflow, $scenario);
        $threw = false;
        $result = null;
        try {
            $result = $workflow === 'retry'
                ? (new NotificationPreSendRetryService())
                    ->requeue($db, $notice, 'qa-test', 'PRE_SEND_CONFIRMED')
                : (new NotificationManualAcceptanceReconciliationService())
                    ->markAccepted($db, $notice, $attempt,
                        'qa-test', 'provider-ref-test', 'evidence-ref-test');
        } catch (Throwable) {
            $threw = true;
        }
        $expectedFailure = $scenario !== 'success';
        if ($expectedFailure !== $threw || $db->transactionOpen) {
            throw new RuntimeException('Uncertain UC-058 operator result: ' . $workflow . '/' . $scenario);
        }
        if (str_starts_with($scenario, 'begin_')) {
            if ($db->begins !== 1 || $db->statements !== 0
                || $db->commits !== 0 || $db->rollbacks !== 1) {
                throw new RuntimeException('Unsafe failed-BEGIN path: ' . $workflow . '/' . $scenario);
            }
        } else {
            $expectedCommit = in_array($scenario, ['commit_false', 'commit_throw', 'success'], true) ? 1 : 0;
            if ($db->begins !== 1 || $db->statements < 1
                || $db->commits !== $expectedCommit
                || (!$expectedCommit && $db->rollbacks !== 1)) {
                throw new RuntimeException('UC-058 operator transaction not exercised: ' . $workflow . '/' . $scenario);
            }
            // Silent audit/history errors must not reach the subsequent
            // outbox UPDATE. In all scenarios, no SMTP is constructed.
            if (in_array($scenario, [
                'retry_history_execute_false', 'retry_history_fetch_false',
                'retry_audit_execute_false', 'retry_audit_rowcount_zero',
            ], true)) {
                foreach ($db->sql as $sql) {
                    if (str_contains($sql, 'UPDATE notification_outbox')) {
                        throw new RuntimeException('Retry reset after unverified history/audit');
                    }
                }
            }
            if (in_array($scenario, [
                'reconcile_update_attempt_execute_false',
                'reconcile_update_attempt_rowcount_zero',
            ], true)) {
                foreach ($db->sql as $sql) {
                    if (str_contains($sql, 'UPDATE notification_outbox')) {
                        throw new RuntimeException('SMTP reconciled without accepted-attempt audit');
                    }
                }
            }
        }
        if ($scenario === 'success') {
            $expected = $workflow === 'retry' ? 'PENDING' : 'SENT';
            if (!is_array($result) || ($result['status'] ?? null) !== $expected) {
                throw new RuntimeException('Expected acknowledged operator outcome missing');
            }
        }
        ++$assertions;
    }

    // A 36-character pile of hyphens must fail the service's own UUID
    // guard BEFORE any BEGIN, even if a caller bypasses the private CLI.
    $db = new Uc058OperatorTxProbePdo($workflow, 'success');
    $blocked = false;
    try {
        if ($workflow === 'retry') {
            (new NotificationPreSendRetryService())
                ->requeue($db, str_repeat('-', 36), 'qa-test', 'PRE_SEND_CONFIRMED');
        } else {
            (new NotificationManualAcceptanceReconciliationService())
                ->markAccepted($db, $notice, str_repeat('-', 36),
                    'qa-test', 'provider-ref-test', 'evidence-ref-test');
        }
    } catch (InvalidArgumentException) {
        $blocked = true;
    }
    if (!$blocked || $db->begins !== 0 || $db->statements !== 0) {
        throw new RuntimeException('Malformed UC-058 operator UUID reached PDO');
    }
    ++$assertions;
}

echo "UC-058 operator transaction fences: {$assertions} PASS / 0 FAIL (fake PDO, no SMTP)\n";
