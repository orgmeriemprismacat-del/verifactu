<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventWriter;

final class RedsysCallbackWorker
{
    private ?PaymentActionEventWriter $paymentEvents = null;
    private string $environment = 'local';

    public function __construct(
        private RedsysCallbackQueueRepository $queue,
        private RedsysJobProcessor $processor,
        private IncidentRepository $incidents,
        private int $maxAttempts,
        private ?SensitiveDataRedactor $redactor = null,
        ?PaymentActionEventWriter $paymentEvents = null,
        string $environment = 'local'
    ) {
        $this->redactor ??= new SensitiveDataRedactor();
        $this->paymentEvents = $paymentEvents;
        $this->environment = $environment;
    }

    /** Only the private Comvive DEV launcher preloads the optional recorder. */
    private function debugCheckpoint(string $phase): void
    {
        if (class_exists(RedsysQueueCronRunRecorder::class, false)) {
            RedsysQueueCronRunRecorder::checkpoint($phase);
        }
    }

    public function runOne(\PDO $db, string $workerId, \DateTimeImmutable $now): ?array
    {
        // An invalid invocation must never reclaim another worker's queue lease.
        if (trim($workerId) === '') {
            throw SifException::validation('Redsys worker identity is required');
        }
        $this->debugCheckpoint('STALE_LOCK_RECOVERY_BEGIN');
        $this->queue->recoverStaleLocks($db, $now);
        $this->debugCheckpoint('STALE_LOCK_RECOVERY_READY');
        $job = $this->queue->claimNext($db, $workerId, $now);
        $this->debugCheckpoint($job === null ? 'QUEUE_CLAIM_EMPTY' : 'QUEUE_CLAIM_ACQUIRED');

        return $this->processClaimedJob($db, $job, $now);
    }

    public function runOneForDsOrder(
        \PDO $db,
        string $dsOrder,
        string $workerId,
        \DateTimeImmutable $now
    ): ?array {
        // Validate before recovery: a malformed targeted request must be read-only.
        if (trim($workerId) === ''
            || preg_match('/^[A-Za-z0-9]{4,40}$/D', trim($dsOrder)) !== 1
        ) {
            throw SifException::validation('Valid DS_ORDER and Redsys worker identity are required');
        }
        $this->debugCheckpoint('STALE_LOCK_RECOVERY_BEGIN');
        $this->queue->recoverStaleLockByDsOrder($db, $dsOrder, $now);
        $this->debugCheckpoint('STALE_LOCK_RECOVERY_READY');
        $job = $this->queue->claimByDsOrder($db, $dsOrder, $workerId, $now);
        $this->debugCheckpoint($job === null ? 'QUEUE_CLAIM_EMPTY' : 'QUEUE_CLAIM_ACQUIRED');

        return $this->processClaimedJob($db, $job, $now);
    }

    private function processClaimedJob(
        \PDO $db,
        ?array $job,
        \DateTimeImmutable $now
    ): ?array {
        if ($job === null) {
            return null;
        }
        // The claim is already committed. Without durable REQUESTED no fiscal
        // processor runs; PROCESSING is left to the existing fenced recovery.
        $this->debugCheckpoint('CLAIM_AUDIT_BEGIN');
        $attempt = $this->beginAudit($db, $job);
        $this->debugCheckpoint('CLAIM_AUDIT_READY');

        // Separate the committed terminal queue transition from cleanup errors.
        // Once PROCESSED has been persisted, a failed RELEASE_LOCK must not
        // lead to a new RETRY/INCIDENT for an already settled receipt.
        $terminalPersisted = false;
        $lockReleaseFailed = false;
        $transitionFailed = false;
        try {
            $dsOrder = (string) ($job['DS_ORDER'] ?? '');
            $this->debugCheckpoint('ORDER_LOCK_BEGIN');
            $orderLock = RedsysOrderCriticalSection::acquire($db, $dsOrder);
            $this->debugCheckpoint('ORDER_LOCK_READY');
            try {
                // A worker can lose its lease while paused before GET_LOCK.
                // Fencing only markProcessed is too late: verify ownership
                // before invoking any invoice/payment/projection processor.
                $this->queue->assertClaimOwned(
                    $db, (int) $job['ID'],
                    (string) $job['LOCKED_BY'], (int) $job['ATTEMPTS']
                );
                // The callback path holds this same session-level lock while
                // committing bank evidence. No contradictory receipt can
                // slip between the worker's preflight and invoice settlement.
                $this->debugCheckpoint('CLAIM_OWNER_READY');
                (new RedsysSignedCallbackEvidenceRepository())
                    ->assertWorkerMaySettle($db, $dsOrder);
                $this->debugCheckpoint('SIGNED_RECEIPT_READY');
                $this->debugCheckpoint('SETTLEMENT_BEGIN');
                $result = $this->completedWorkerResult($this->processor->process($db, $job));
                $this->debugCheckpoint('SETTLEMENT_RETURNED');
                try {
                    $result = $this->transition($db, $attempt, $job, 'PROCESSED',
                        ($result['idempotency_reused'] ?? false) === true ? 'REUSED' : 'SUCCEEDED',
                        function () use ($db, $job, $result, $now): array {
                            $this->queue->markProcessed(
                                $db, (int) $job['ID'], $result, $now,
                                (string) $job['LOCKED_BY'], (int) $job['ATTEMPTS']
                            );
                            return $result;
                        });
                } catch (\Throwable $failure) {
                    $transitionFailed = true;
                    throw $failure;
                }
                $terminalPersisted = true;
                $this->debugCheckpoint('QUEUE_PROCESSED_COMMITTED');
                return $result;
            } finally {
                try {
                    RedsysOrderCriticalSection::release($db, $orderLock);
                } catch (\Throwable $releaseFailure) {
                    $lockReleaseFailed = true;
                    throw $releaseFailure;
                }
            }
        } catch (\Throwable $exception) {
            $this->debugCheckpoint('CLAIM_PROCESSING_FAILED');
            if ($terminalPersisted || $lockReleaseFailed || $transitionFailed) {
                // A failed lock release leaves session ownership uncertain:
                // never reuse this connection for another queue transition.
                // A committed PROCESSED result stays final; otherwise leave
                // PROCESSING for the fenced reaper to recover safely.
                throw $exception;
            }
            if ($exception instanceof StaleRedsysJobClaimException) {
                // Another worker now owns this claim; leave its state untouched.
                $attempt?->fail($exception);
                throw $exception;
            }
            $attempts = (int) $job['ATTEMPTS'];
            $safeMessage = $this->redactor->redact($exception->getMessage());
            $functional = $exception instanceof SifException
                && in_array($exception->getCode(), [409, 422], true);

            if ($functional || $attempts >= $this->maxAttempts) {
                $this->debugCheckpoint('CLAIM_TO_INCIDENT');
                return $this->transition($db, $attempt, $job, 'INCIDENT', $functional ? 'REJECTED' : 'FAILED',
                    function () use ($db, $job, $exception, $safeMessage): array {
                        $incident = $this->moveToIncident($db, $job, $exception, $safeMessage);
                        return ['ok' => false, 'status' => 'INCIDENT',
                            'incident_id' => $incident['incident_id'], 'uuid_incident' => $incident['uuid_incident']];
                    }, $exception);
            }

            $this->debugCheckpoint('CLAIM_TO_RETRY');
            $delay = $this->retryDelayMinutes($attempts);
            return $this->transition($db, $attempt, $job, 'RETRY', 'QUEUED',
                function () use ($db, $job, $now, $delay, $safeMessage): array {
                    $this->queue->markRetry($db, (int) $job['ID'], $now->modify("+{$delay} minutes"),
                        $safeMessage, (string) $job['LOCKED_BY'], (int) $job['ATTEMPTS']);
                    return ['ok' => false, 'status' => 'RETRY'];
                }, $exception);
        }
    }

    private function beginAudit(\PDO $db, array $job): ?PaymentActionAttempt
    {
        if ($this->paymentEvents === null) { return null; }
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => $this->environment],
            ['request_id' => (new UuidGenerator())->generate(),
             'actor_id' => (string) $job['LOCKED_BY'], 'roles' => ['SYSTEM']],
            ['correlation_id' => (string) $job['UUID_JOB']],
            'REDSYS_WORKER_RESULT', 'REDSYS_WORKER', 'UC086_WORKER_RESULT'
        );
        $context['changeset'] = $this->auditMetadata($job, 'PROCESSING');
        return (new PaymentActionGateway($db, new TransactionRunner($db), $this->paymentEvents))->begin($context);
    }

    private function transition(
        \PDO $db, ?PaymentActionAttempt $attempt, array $job, string $state,
        string $auditResult, callable $operation, ?\Throwable $error = null
    ): array {
        if ($attempt === null) { return $operation(); }
        $result = (new PaymentActionGateway($db, new TransactionRunner($db), $this->paymentEvents))
            ->runStarted($attempt, function () use ($operation, $job, $state, $auditResult, $error): array {
                $result = $operation();
                $result['payment_audit_result'] = $auditResult;
                $result['payment_audit_changeset'] = $this->auditMetadata($job, $state);
                if ($error !== null) {
                    $result['payment_audit_changeset']['error_type'] = $error::class;
                }
                return $result;
            });
        unset($result['payment_audit_result'], $result['payment_audit_changeset']);
        return $result;
    }

    private function auditMetadata(array $job, string $state): array
    {
        // Queue phase only. A retry/failure never claims that earlier committed
        // money, fiscal documents or remote projections were rolled back.
        return ['scope' => 'REDSYS_WORKER_QUEUE_RESULT', 'uuid_job' => $job['UUID_JOB'],
            'uuid_intent' => $job['UUID_INTENT'], 'attempt' => (int) $job['ATTEMPTS'], 'queue_state' => $state];
    }

    private function moveToIncident(
        \PDO $db,
        array $job,
        \Throwable $exception,
        string $safeMessage
    ): array {
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $this->queue->markIncident(
                $db, (int) $job['ID'], $safeMessage,
                (string) $job['LOCKED_BY'], (int) $job['ATTEMPTS']
            );
            $incident = $this->incidents->openDetailedWithJournal($db, [
                'uuid_factura' => $job['UUID_FACTURA'] ?? null,
                'resource_type' => 'REDSYS_CALLBACK_JOB',
                'resource_id' => (string) ($job['UUID_JOB'] ?? $job['ID']),
                'source_type' => 'REDSYS_WORKER',
                'source_id' => (string) ($job['UUID_JOB'] ?? $job['ID']),
                'type' => 'REDSYS_CALLBACK',
                'message' => $this->incidentDetails($job, $exception, $safeMessage),
                'severity' => 'HIGH',
                'correlation_id' => (string) ($job['UUID_JOB'] ?? ('REDSYS_QUEUE:' . $job['ID'])),
                'idempotency_key' => 'REDSYS_CALLBACK|JOB:' . (string) ($job['UUID_JOB'] ?? $job['ID']),
                'reason_code' => 'CALLBACK_PROCESSING_FAILED',
            ], [
                'actor_id' => 'redsys-callback-worker',
                'actor_role' => 'SYSTEM',
            ]);

            if ($ownsTransaction) {
                $db->commit();
            }

            return $incident;
        } catch (\Throwable $failure) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $failure;
        }
    }

    private function completedWorkerResult(array $result): array
    {
        $this->assertCompletedResult($result);
        // InvoiceService uses status for its fiscal projection. Convert only
        // at this queue boundary, after postcommit consumers have completed.
        $status = $result['status'] ?? null;
        if (is_array($status)) {
            if (array_key_exists('fiscal_status', $result) && $result['fiscal_status'] !== $status) {
                throw SifException::conflict('Conflicting Redsys fiscal status projections');
            }
            $result['fiscal_status'] = $status;
            $result['status'] = 'PROCESSED';
        } elseif ($status !== null && !is_string($status)) {
            throw SifException::conflict('Redsys callback processor returned an invalid worker status');
        }

        // Apply the SAME completion contract as the CLI before persisting a
        // terminal success. A malformed result must not leave PROCESSED in
        // the database and then be rejected by its consumer outside the worker.
        try {
            (new RedsysWorkerResultClassifier())->classify($result);
        } catch (\UnexpectedValueException) {
            throw SifException::conflict('Redsys callback processor returned an invalid terminal status');
        }
        return $result;
    }

    private function assertCompletedResult(array $result): void
    {
        if (($result['ok'] ?? null) !== true) {
            throw SifException::conflict(
                'Redsys callback processor returned an unsuccessful result'
            );
        }

        foreach (['uuid_factura', 'uuid_payment'] as $field) {
            if (!isset($result[$field])
                || !is_string($result[$field])
                || trim($result[$field]) === ''
            ) {
                throw SifException::conflict(
                    'Redsys callback result is incomplete: missing ' . $field
                );
            }
        }
    }

    private function retryDelayMinutes(int $attempts): int
    {
        return match ($attempts) {
            1 => 1,
            2 => 5,
            3 => 15,
            default => 60,
        };
    }

    private function incidentDetails(array $job, \Throwable $exception, string $safeMessage): string
    {
        $details = json_encode([
            'ds_order' => $job['DS_ORDER'] ?? null,
            'uuid_job' => $job['UUID_JOB'] ?? null,
            'exception' => $exception::class,
            'message' => $safeMessage,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $details === false ? $safeMessage : $details;
    }
}
