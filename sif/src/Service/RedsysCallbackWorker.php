<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\CommitOutcomeUnknownException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;

final class RedsysCallbackWorker
{
    public function __construct(
        private RedsysCallbackQueueRepository $queue,
        private RedsysJobProcessor $processor,
        private IncidentRepository $incidents,
        private int $maxAttempts,
        private ?SensitiveDataRedactor $redactor = null,
        private ?RedsysWorkerPaymentAuditTrail $paymentAudit = null
    ) {
        $this->redactor ??= new SensitiveDataRedactor();
        $this->paymentAudit ??= new RedsysWorkerPaymentAuditTrail();
    }

    public function runOne(\PDO $db, string $workerId, \DateTimeImmutable $now): ?array
    {
        // An invalid invocation must never reclaim another worker's queue lease.
        if (trim($workerId) === '') {
            throw SifException::validation('Redsys worker identity is required');
        }
        $this->queue->recoverStaleLocks($db, $now);
        $job = $this->queue->claimNext($db, $workerId, $now);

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
        $this->queue->recoverStaleLockByDsOrder($db, $dsOrder, $now);
        $job = $this->queue->claimByDsOrder($db, $dsOrder, $workerId, $now);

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

        // The queue claim is already durable. If REQUESTED cannot be saved,
        // do not enter a processor that may charge, issue, or emit anything.
        try {
            $auditContext = $this->paymentAudit->requested($db, $job);
        } catch (\Throwable $error) {
            try {
                $this->queue->markRetry(
                    $db, (int) $job['ID'], $now->modify('+5 minutes'),
                    'UC086_REQUEST_AUDIT_UNAVAILABLE',
                    (string) $job['LOCKED_BY'], (int) $job['ATTEMPTS']
                );
            } catch (\Throwable) {
                // Preserve the audit failure; stale claims remain recoverable.
            }
            throw $error;
        }

        try {
            $result = $this->processClaimedJobOutcome($db, $job, $now);
        } catch (\Throwable $error) {
            // Processing may have committed before a postcommit/ACK failure.
            // PARTIAL is an observation, never a claim that money rolled back.
            $this->paymentAudit->interrupted($db, $auditContext);
            throw $error;
        }
        // Deliberately OUTSIDE the processor's retry/incident catch: losing
        // this audit after ACK must not queue another banking operation.
        $this->paymentAudit->completed($db, $auditContext, $result);
        return $result;
    }

    private function processClaimedJobOutcome(
        \PDO $db,
        array $job,
        \DateTimeImmutable $now
    ): array {
        try {
            $dsOrder = (string) ($job['DS_ORDER'] ?? '');
            $orderLock = RedsysOrderCriticalSection::acquire($db, $dsOrder);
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
                (new RedsysSignedCallbackEvidenceRepository())
                    ->assertWorkerMaySettle($db, $dsOrder);
                $result = $this->completedWorkerResult($this->processor->process($db, $job));
                $this->queue->markProcessed(
                    $db, (int) $job['ID'], $result, $now,
                    (string) $job['LOCKED_BY'], (int) $job['ATTEMPTS']
                );
                return $result;
            } finally {
                RedsysOrderCriticalSection::release($db, $orderLock);
            }
        } catch (\Throwable $exception) {
            if ($exception instanceof StaleRedsysJobClaimException) {
                // Another worker now owns this claim; leave its state untouched.
                throw $exception;
            }
            $attempts = (int) $job['ATTEMPTS'];
            $safeMessage = $this->redactor->redact($exception->getMessage());
            $functional = $exception instanceof SifException
                && in_array($exception->getCode(), [409, 422], true);

            // A lost/ambiguous COMMIT cannot be retried blindly: the external
            // receipt or fiscal movement may already be committed.
            if ($functional || $attempts >= $this->maxAttempts
                || $exception instanceof CommitOutcomeUnknownException) {
                $incident = $this->moveToIncident($db, $job, $exception, $safeMessage);

                return [
                    'ok' => false,
                    'status' => 'INCIDENT',
                    'incident_id' => $incident['incident_id'],
                    'uuid_incident' => $incident['uuid_incident'],
                ];
            }

            $delay = $this->retryDelayMinutes($attempts);
            $this->queue->markRetry(
                $db,
                (int) $job['ID'],
                $now->modify("+{$delay} minutes"),
                $safeMessage,
                (string) $job['LOCKED_BY'],
                (int) $job['ATTEMPTS']
            );

            return ['ok' => false, 'status' => 'RETRY'];
        }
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
