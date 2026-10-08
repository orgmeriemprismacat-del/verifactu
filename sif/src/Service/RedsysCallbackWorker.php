<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;

final class RedsysCallbackWorker
{
    public function __construct(
        private RedsysCallbackQueueRepository $queue,
        private RedsysJobProcessor $processor,
        private IncidentRepository $incidents,
        private int $maxAttempts,
        private ?SensitiveDataRedactor $redactor = null
    ) {
        $this->redactor ??= new SensitiveDataRedactor();
    }

    public function runOne(\PDO $db, string $workerId, \DateTimeImmutable $now): ?array
    {
        $this->queue->recoverStaleLocks($db, $now);
        $job = $this->queue->claimNext($db, $workerId, $now);
        if ($job === null) {
            return null;
        }

        $claimAttempt = (int) $job['ATTEMPTS'];

        try {
            $result = $this->processor->process($db, $job);
            $this->assertCompleteCourseResult($job, $result);
            $this->queue->markProcessed(
                $db,
                (int) $job['ID'],
                $result,
                $now,
                $workerId,
                $claimAttempt
            );

            return $result;
        } catch (StaleRedsysJobClaimException) {
            return $this->staleAttemptResult($job);
        } catch (\Throwable $exception) {
            $safeMessage = $this->redactor->redact($exception->getMessage());
            $functional = $exception instanceof SifException
                && in_array($exception->getCode(), [409, 422], true);

            if ($functional || $claimAttempt >= $this->maxAttempts) {
                try {
                    $incident = $this->moveToIncident(
                        $db,
                        $job,
                        $exception,
                        $safeMessage,
                        $workerId,
                        $claimAttempt
                    );
                } catch (StaleRedsysJobClaimException) {
                    return $this->staleAttemptResult($job);
                }

                return [
                    'ok' => false,
                    'status' => 'INCIDENT',
                    'incident_id' => $incident['incident_id'],
                    'uuid_incident' => $incident['uuid_incident'],
                ];
            }

            $delay = $this->retryDelayMinutes($claimAttempt);
            try {
                $this->queue->markRetry(
                    $db,
                    (int) $job['ID'],
                    $now->modify("+{$delay} minutes"),
                    $safeMessage,
                    $workerId,
                    $claimAttempt
                );
            } catch (StaleRedsysJobClaimException) {
                return $this->staleAttemptResult($job);
            }

            return ['ok' => false, 'status' => 'RETRY'];
        }
    }

    private function moveToIncident(
        \PDO $db,
        array $job,
        \Throwable $exception,
        string $safeMessage,
        string $workerId,
        int $claimAttempt
    ): array {
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $this->queue->markIncident(
                $db,
                (int) $job['ID'],
                $safeMessage,
                $workerId,
                $claimAttempt
            );
            $incident = $this->incidents->openDetailed($db, [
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

    private function assertCompleteCourseResult(array $job, array $result): void
    {
        if (strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? ''))) !== 'CURS') {
            return;
        }

        if (($result['ok'] ?? false) !== true
            || trim((string) ($result['uuid_factura'] ?? '')) === ''
            || trim((string) ($result['uuid_payment'] ?? '')) === ''
        ) {
            throw SifException::conflict(
                'Processed Redsys course job must return invoice and payment identifiers'
            );
        }
    }

    private function staleAttemptResult(array $job): array
    {
        return [
            'ok' => false,
            'status' => 'STALE_ATTEMPT',
            'uuid_job' => $job['UUID_JOB'] ?? null,
        ];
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
