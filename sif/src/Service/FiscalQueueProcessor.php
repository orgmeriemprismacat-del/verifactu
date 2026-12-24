<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\AeatDeliveryUncertainException;
use Prisma\Sif\Exception\AeatNotSentException;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalQueueRepository, FiscalQueueIncidentRepository};

final class FiscalQueueProcessor
{
    public function __construct(
        private TransactionRunner $transactions,
        private FiscalQueueRepository $queue,
        private AeatTransport $transport,
        private int $maxAttempts = 3,
        private int $baseRetrySeconds = 60,
        private int $maxRetrySeconds = 3600,
        private ?AeatSubmissionAttemptRepository $attempts = null,
        private ?RectificationSourceAeatSendGuard $rectificationSourceGuard = null
    ) {
        if ($maxAttempts < 1) {
            throw new \InvalidArgumentException('maxAttempts must be at least 1.');
        }
        if ($baseRetrySeconds < 1 || $maxRetrySeconds < $baseRetrySeconds) {
            throw new \InvalidArgumentException('Invalid retry backoff configuration.');
        }
        $this->rectificationSourceGuard ??= new RectificationSourceAeatSendGuard();
    }

    public function processNext(): array
    {
        if (!FiscalRuntimeFlags::aeatEnabled()) {
            return ['ok' => true, 'processed' => false, 'reason' => 'AEAT_SEND_DISABLED'];
        }
        $item = $this->transactions->run(
            fn (\PDO $db): ?array => $this->queue->claimNext($db, $this->maxAttempts)
        );
        if ($item === null) {
            return ['ok' => true, 'processed' => false];
        }

        $payload = json_decode((string) $item['PAYLOAD_JSON'], true);
        if (!is_array($payload)) {
            return $this->integrityFailure($item, new \RuntimeException('Invalid queued fiscal payload.'));
        }

        try {
            $this->transactions->run(function (\PDO $db) use ($item): void {
                $this->queue->assertClaimOwnership($db, $item);
                $this->queue->assertImmutablePayload($db, $item, new PayloadIdempotencyValidator());
            });
        } catch (\PDOException $exception) {
            // A failed read is not evidence of fiscal payload corruption.
            // No remote attempt has started: use the bounded retry policy.
            return $this->failure($item, $exception);
        } catch (SifException $exception) {
            if ($exception->getCode() === 409) {
                return $this->integrityFailure($item, $exception);
            }
            return $this->reviewHold($item, null, $exception, 'AEAT_INTEGRITY_CHECK_UNAVAILABLE', false);
        } catch (\Throwable $exception) {
            return $this->reviewHold($item, null, $exception, 'AEAT_INTEGRITY_CHECK_UNAVAILABLE', false);
        }

        // Fiscal dependency preflight must precede remote attempt persistence and HTTP.
        // SQL and infrastructure failures are held separately from fiscal rejection.
        try {
            $this->transactions->run(function (\PDO $db) use ($item): void {
                $this->rectificationSourceGuard->assertSendable(
                    $db,
                    (string) ($item['UUID_FACTURA'] ?? '')
                );
            });
        } catch (SifException $exception) {
            return $this->reviewHold(
                $item,
                null,
                $exception,
                'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED',
                false
            );
        } catch (\Throwable $exception) {
            return $this->reviewHold(
                $item,
                null,
                $exception,
                'UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE',
                false
            );
        }

        $attemptUuid = null;
        $attemptEvidenceId = null;
        if ($this->attempts !== null) {
            try {
                $attemptContext = $this->transactions->run(
                    fn (\PDO $db): array => $this->attempts->begin($db, $item, $payload)
                );
                $attemptUuid = (string) ($attemptContext['uuid_attempt'] ?? '');
                $attemptEvidenceId = (string) ($attemptContext['evidence_id'] ?? '');
                if ($attemptUuid === '' || $attemptEvidenceId === '') {
                    throw new \RuntimeException('AEAT attempt context is incomplete.');
                }
            } catch (\Throwable $exception) {
                return $this->failure($item, $exception);
            }
        }

        $transportPayload = $payload;
        if ($attemptUuid !== null && $attemptEvidenceId !== null) {
            $transportPayload['_sif_submission_attempt'] = [
                'uuid_attempt' => $attemptUuid,
                'evidence_id' => $attemptEvidenceId,
            ];
        }

        try {
            $transportResult = $this->transport->send($transportPayload);
        } catch (AeatDeliveryUncertainException $exception) {
            $exceptionEvidenceId = $exception->evidenceId();
            if ($attemptEvidenceId !== null
                && $exceptionEvidenceId !== null
                && !hash_equals($attemptEvidenceId, $exceptionEvidenceId)
            ) {
                return $this->reviewHold(
                    $item,
                    $attemptUuid,
                    new \RuntimeException(
                        'AEAT evidence reference differs from the preassigned submission attempt.'
                    ),
                    'AEAT_EVIDENCE_REFERENCE_MISMATCH',
                    true,
                    $attemptEvidenceId
                );
            }

            if ($attemptUuid !== null
                && $attemptEvidenceId !== null
                && $exception->responseSha256() !== null
                && $exception->httpStatus() !== null
            ) {
                try {
                    $this->transactions->run(
                        function (\PDO $db) use (
                            $attemptUuid,
                            $attemptEvidenceId,
                            $exception
                        ): void {
                            $this->attempts->anchorEvidenceResponse(
                                $db,
                                $attemptUuid,
                                $attemptEvidenceId,
                                (string) $exception->responseSha256(),
                                (int) $exception->httpStatus()
                            );
                        }
                    );
                } catch (\Throwable $anchorError) {
                    return $this->reviewHold(
                        $item,
                        $attemptUuid,
                        $anchorError,
                        'AEAT_EVIDENCE_ANCHOR_ERROR',
                        true,
                        $attemptEvidenceId
                    );
                }
            }

            return $this->reviewHold(
                $item,
                $attemptUuid,
                $exception,
                'AEAT_DELIVERY_UNCERTAIN',
                true,
                $attemptEvidenceId
            );
        } catch (\Throwable $exception) {
            // Only an explicit pre-send failure certifies that retry cannot
            // duplicate an externally accepted record. Unknown failures hold.
            if (!$exception instanceof AeatNotSentException) {
                return $this->reviewHold(
                    $item, $attemptUuid, $exception, 'AEAT_DELIVERY_UNCERTAIN', true, $attemptEvidenceId
                );
            }
            if ($attemptUuid !== null) {
                try {
                    $this->transactions->run(
                        function (\PDO $db) use ($attemptUuid, $exception): void {
                            $this->attempts->fail($db, $attemptUuid, 'FAILED', $exception->getMessage());
                        }
                    );
                } catch (\Throwable) {
                    return $this->reviewHold($item, $attemptUuid, $exception, 'AEAT_ATTEMPT_PERSISTENCE_ERROR', false);
                }
            }
            return $this->failure($item, $exception);
        }

        $transportResponse = $transportResult['response'] ?? null;
        $transportEvidenceId = is_array($transportResponse)
            ? ($transportResponse['evidence_id'] ?? null)
            : null;

        if ($attemptEvidenceId !== null
            && is_string($transportEvidenceId)
            && !hash_equals($attemptEvidenceId, $transportEvidenceId)
        ) {
            return $this->reviewHold(
                $item,
                $attemptUuid,
                new \RuntimeException(
                    'AEAT evidence reference differs from the preassigned submission attempt.'
                ),
                'AEAT_EVIDENCE_REFERENCE_MISMATCH',
                true,
                $attemptEvidenceId
            );
        }

        $transportResponseSha256 = is_array($transportResponse)
            ? ($transportResponse['response_sha256'] ?? null)
            : null;
        $transportHttpStatus = is_array($transportResponse)
            ? ($transportResponse['evidence_http_status'] ?? null)
            : null;

        if ($attemptUuid !== null
            && $attemptEvidenceId !== null
            && is_string($transportResponseSha256)
            && preg_match('/^[a-f0-9]{64}$/D', $transportResponseSha256) === 1
            && is_int($transportHttpStatus)
        ) {
            try {
                $this->transactions->run(
                    function (\PDO $db) use (
                        $attemptUuid,
                        $attemptEvidenceId,
                        $transportResponseSha256,
                        $transportHttpStatus
                    ): void {
                        $this->attempts->anchorEvidenceResponse(
                            $db,
                            $attemptUuid,
                            $attemptEvidenceId,
                            $transportResponseSha256,
                            $transportHttpStatus
                        );
                    }
                );
            } catch (\Throwable $anchorError) {
                return $this->reviewHold(
                    $item,
                    $attemptUuid,
                    $anchorError,
                    'AEAT_EVIDENCE_ANCHOR_ERROR',
                    true,
                    $attemptEvidenceId
                );
            }
        }

        $status = strtoupper((string) ($transportResult['status'] ?? ''));
        if (!in_array($status, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
            return $this->reviewHold(
                $item,
                $attemptUuid,
                new \RuntimeException('Invalid AEAT transport status.'),
                'AEAT_REMOTE_RESULT_INVALID',
                true,
                is_string($transportEvidenceId) ? $transportEvidenceId : null
            );
        }
        $response = $transportResponse;
        if (!is_array($response)) {
            return $this->reviewHold(
                $item,
                $attemptUuid,
                new \RuntimeException('Invalid AEAT transport response.'),
                'AEAT_REMOTE_RESULT_INVALID',
                true
            );
        }

        if ($attemptUuid !== null) {
            try {
                $this->transactions->run(
                    function (\PDO $db) use ($attemptUuid, $status, $response): void {
                        $this->attempts->complete($db, $attemptUuid, $status, $response);
                    }
                );
            } catch (\Throwable $exception) {
                return $this->reviewHold(
                    $item,
                    $attemptUuid,
                    $exception,
                    'AEAT_REMOTE_RESULT_NOT_PERSISTED',
                    true,
                    $attemptEvidenceId
                );
            }
        }

        try {
            $this->transactions->run(function (\PDO $db) use ($item, $status, $response, $transportResult): void {
                $this->queue->complete(
                    $db,
                    $item,
                    $status,
                    $response,
                    isset($transportResult['request_xml']) ? (string) $transportResult['request_xml'] : null
                );
            });
        } catch (\Throwable $exception) {
            return $this->reviewHold($item, $attemptUuid, $exception, 'AEAT_REMOTE_RESULT_PENDING_LOCAL_COMMIT', false);
        }

        return [
            'ok' => true,
            'processed' => true,
            'queue_id' => (int) $item['ID'],
            'attempts' => (int) $item['ATTEMPTS'],
            'attempt_uuid' => $attemptUuid,
            'aeat_status' => $status,
            'queue_status' => $status === 'REJECTED' ? 'DEAD_LETTER' : 'SENT',
            'requires_review' => ($response['requires_review'] ?? false) === true
                || ($response['duplicate'] ?? false) === true || $status !== 'ACCEPTED',
        ];
    }

    public function processBatch(int $limit): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Batch limit must be between 1 and 100.');
        }

        if (!FiscalRuntimeFlags::aeatEnabled()) {
            return ['ok' => true, 'processed' => 0, 'results' => [], 'reason' => 'AEAT_SEND_DISABLED'];
        }

        $results = [];
        for ($index = 0; $index < $limit; $index++) {
            $result = $this->processNext();
            if (!$result['processed']) {
                break;
            }
            $results[] = $result;
            if (!$result['ok']) {
                break;
            }
        }

        return [
            'ok' => !array_filter($results, static fn (array $result): bool => !$result['ok']),
            'processed' => count($results),
            'results' => $results,
        ];
    }

    public function recoverStaleLocks(int $olderThanSeconds, ?\DateTimeImmutable $now = null): int
    {
        if ($olderThanSeconds < 60) {
            throw new \InvalidArgumentException('Stale lock threshold must be at least 60 seconds.');
        }

        if (!FiscalRuntimeFlags::aeatEnabled()) {
            return 0;
        }

        return $this->transactions->run(function (\PDO $db) use ($olderThanSeconds, $now): int {
            // Claims persist LOCKED_AT with this MySQL session's NOW(). Read
            // one cutoff in the same clock and reuse it for selection/update,
            // even if the statements cross a second boundary. An injected
            // clock is an instant, converted to the session timezone by MySQL.
            $clock = $db->prepare($now === null
                ? 'SELECT DATE_SUB(NOW(), INTERVAL ? SECOND)'
                : 'SELECT DATE_SUB(FROM_UNIXTIME(?), INTERVAL ? SECOND)');
            $clock->execute($now === null
                ? [$olderThanSeconds]
                : [$now->getTimestamp(), $olderThanSeconds]);
            $lockedBefore = $clock->fetchColumn();
            if (!is_string($lockedBefore)
                || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.0{1,6})?$/D', $lockedBefore) !== 1
            ) {
                throw new \RuntimeException('AEAT stale recovery database clock is unavailable.');
            }
            // PDO may expose redundant fractional zeros for these second-resolution expressions.
            $lockedBefore = substr($lockedBefore, 0, 19);

            $stmt = $db->prepare(
                "SELECT ID, UUID_FACTURA
                 FROM fiscal_queue
                 WHERE STATUS = 'PROCESSING' AND LOCKED_AT IS NOT NULL AND LOCKED_AT < ?
                 ORDER BY ID
                 FOR UPDATE"
            );
            $stmt->execute([$lockedBefore]);
            $stale = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            if ($this->attempts !== null) {
                $attempt = $db->prepare(
                    'SELECT UUID_ATTEMPT, STATUS
                     FROM aeat_submission_attempt
                     WHERE FISCAL_QUEUE_ID = ?
                     ORDER BY ATTEMPT_NO DESC, ID DESC
                     LIMIT 1
                     FOR UPDATE'
                );
                foreach ($stale as $item) {
                    $attempt->execute([(int) $item['ID']]);
                    $latest = $attempt->fetch(\PDO::FETCH_ASSOC);
                    if (is_array($latest)
                        && strtoupper((string) $latest['STATUS']) === 'STARTED'
                    ) {
                        $this->attempts->markStartedUncertain(
                            $db,
                            (string) $latest['UUID_ATTEMPT'],
                            'Stale PROCESSING recovered to REVIEW; remote delivery outcome is uncertain'
                        );
                    }
                }
            }

            $recovered = $this->queue->recoverStaleLocks($db, $lockedBefore);
            foreach ($stale as $item) {
                (new FiscalQueueIncidentRepository())->openDetailedWithJournal($db, [
                    'uuid_factura' => (string) $item['UUID_FACTURA'],
                    'resource_type' => 'FISCAL_QUEUE',
                    'resource_id' => (string) $item['ID'],
                    'source_type' => 'AEAT_WORKER',
                    'source_id' => (string) $item['ID'],
                    'type' => 'AEAT_STALE_PROCESSING',
                    'message' => 'Queue ID ' . $item['ID']
                        . ': stale PROCESSING moved to REVIEW; delivery outcome must be reconciled before resend',
                    'severity' => 'HIGH',
                    'correlation_id' => 'FISCAL_QUEUE:' . $item['ID'],
                    'idempotency_key' => 'AEAT_STALE_PROCESSING|QUEUE:' . $item['ID'],
                    'reason_code' => 'STALE_DELIVERY_REQUIRES_REVIEW',
                ], [
                    'actor_id' => 'sif-aeat-worker',
                    'actor_role' => 'SYSTEM',
                ]);
            }

            return $recovered;
        });
    }

    private function integrityFailure(array $item, \Throwable $exception): array
    {
        $message = 'Fiscal queue integrity mismatch: ' . $exception->getMessage();
        $incident = $this->transactions->run(function (\PDO $db) use ($item, $message): array {
            $this->queue->rejectIntegrity($db, $item, $message);

            return (new FiscalQueueIncidentRepository())->openDetailedWithJournal($db, [
                'uuid_factura' => (string) $item['UUID_FACTURA'],
                'resource_type' => 'FISCAL_QUEUE',
                'resource_id' => (string) $item['ID'],
                'source_type' => 'AEAT_WORKER',
                'source_id' => (string) $item['ID'],
                'type' => 'FISCAL_PAYLOAD_CONFLICT',
                'message' => 'Queue ID ' . $item['ID'] . ': ' . $message,
                'severity' => 'CRITICAL',
                'correlation_id' => 'FISCAL_QUEUE:' . $item['ID'],
                'idempotency_key' => 'FISCAL_PAYLOAD_CONFLICT|QUEUE:' . $item['ID'],
                'reason_code' => 'IMMUTABLE_PAYLOAD_MISMATCH',
            ], [
                'actor_id' => 'sif-aeat-worker',
                'actor_role' => 'SYSTEM',
            ]);
        });

        return [
            'ok' => false,
            'processed' => true,
            'queue_id' => (int) $item['ID'],
            'attempts' => (int) $item['ATTEMPTS'],
            'queue_status' => 'DEAD_LETTER',
            'next_retry_at' => null,
            'incident_id' => $incident['incident_id'],
            'uuid_incident' => $incident['uuid_incident'],
            'error' => $message,
        ];
    }

    private function failure(array $item, \Throwable $exception): array
    {
        // Saturating integer backoff: even an extreme attempt count cannot
        // overflow to a float or produce a scientific-notation SQL interval.
        $delay = $this->baseRetrySeconds;
        for ($attempt = 1; $attempt < (int) $item['ATTEMPTS'] && $delay < $this->maxRetrySeconds; ++$attempt) {
            $delay = $delay > intdiv($this->maxRetrySeconds, 2)
                ? $this->maxRetrySeconds
                : $delay * 2;
        }

        $outcome = $this->transactions->run(function (\PDO $db) use (
            $item,
            $exception,
            $delay
        ): array {
            $nextRetryAt = null;
            if ((int) $item['ATTEMPTS'] < $this->maxAttempts) {
                // The claim's due check also uses MySQL NOW(). Never schedule
                // this DATETIME using the PHP host's timezone or wall clock.
                $clock = $db->prepare('SELECT DATE_ADD(NOW(), INTERVAL ? SECOND)');
                $clock->execute([$delay]);
                $nextRetryAt = $clock->fetchColumn();
                if (!is_string($nextRetryAt)
                    || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.0{1,6})?$/D', $nextRetryAt) !== 1
                ) {
                    throw new \RuntimeException('AEAT retry database clock is unavailable.');
                }
                // Match the queue DATETIME(0) without discarding any non-zero precision.
                $nextRetryAt = substr($nextRetryAt, 0, 19);
            }
            $status = $this->queue->fail(
                $db,
                $item,
                $exception->getMessage(),
                $this->maxAttempts,
                $nextRetryAt
            );

            $incident = null;
            if ($status === 'DEAD_LETTER') {
                $incident = (new FiscalQueueIncidentRepository())->openDetailedWithJournal($db, [
                    'uuid_factura' => (string) $item['UUID_FACTURA'],
                    'resource_type' => 'FISCAL_QUEUE',
                    'resource_id' => (string) $item['ID'],
                    'source_type' => 'AEAT_WORKER',
                    'source_id' => (string) $item['ID'],
                    'type' => 'AEAT_DEAD_LETTER',
                    'message' => 'Queue ID ' . $item['ID'] . ': ' . $exception->getMessage(),
                    'severity' => 'HIGH',
                    'correlation_id' => 'FISCAL_QUEUE:' . $item['ID'],
                    'idempotency_key' => 'AEAT_DEAD_LETTER|QUEUE:' . $item['ID'],
                    'reason_code' => 'AEAT_RETRIES_EXHAUSTED',
                ], [
                    'actor_id' => 'sif-aeat-worker',
                    'actor_role' => 'SYSTEM',
                ]);
            }

            return ['status' => $status, 'incident' => $incident, 'next_retry_at' => $nextRetryAt];
        });

        $status = $outcome['status'];
        $incident = $outcome['incident'];

        return [
            'ok' => false,
            'processed' => true,
            'queue_id' => (int) $item['ID'],
            'attempts' => (int) $item['ATTEMPTS'],
            'queue_status' => $status,
            'next_retry_at' => $status === 'RETRY' ? $outcome['next_retry_at'] : null,
            'incident_id' => is_array($incident) ? $incident['incident_id'] : null,
            'uuid_incident' => is_array($incident) ? $incident['uuid_incident'] : null,
            'error' => $exception->getMessage(),
        ];
    }

    private function reviewHold(
        array $item,
        ?string $attemptUuid,
        \Throwable $exception,
        string $incidentType,
        bool $markAttemptUncertain,
        ?string $evidenceIdOverride = null
    ): array {
        $message = $exception->getMessage();
        $evidenceId = $evidenceIdOverride;
        if ($evidenceId === null && $exception instanceof AeatDeliveryUncertainException) {
            $evidenceId = $exception->evidenceId();
        }
        $incident = $this->transactions->run(function (\PDO $db) use (
            $item,
            $attemptUuid,
            $message,
            $incidentType,
            $markAttemptUncertain,
            $evidenceId
        ): array {
            if ($attemptUuid !== null && $markAttemptUncertain && $this->attempts !== null) {
                $this->attempts->fail($db, $attemptUuid, 'UNCERTAIN', $message, $evidenceId);
            }
            $this->queue->holdForReview($db, $item, $message);

            return (new FiscalQueueIncidentRepository())->openDetailedWithJournal($db, [
                'uuid_factura' => (string) $item['UUID_FACTURA'],
                'resource_type' => 'FISCAL_QUEUE',
                'resource_id' => (string) $item['ID'],
                'source_type' => 'AEAT_WORKER',
                'source_id' => (string) $item['ID'],
                'type' => $incidentType,
                'message' => 'Queue ID ' . $item['ID'] . ': ' . $message,
                'severity' => 'HIGH',
                'correlation_id' => 'FISCAL_QUEUE:' . $item['ID'],
                'idempotency_key' => $incidentType . '|QUEUE:' . $item['ID'],
                'reason_code' => $incidentType,
            ], [
                'actor_id' => 'sif-aeat-worker',
                'actor_role' => 'SYSTEM',
            ]);
        });

        return [
            'ok' => false,
            'processed' => true,
            'queue_id' => (int) $item['ID'],
            'attempts' => (int) $item['ATTEMPTS'],
            'attempt_uuid' => $attemptUuid,
            'queue_status' => 'REVIEW',
            'requires_review' => true,
            'next_retry_at' => null,
            'incident_id' => $incident['incident_id'],
            'uuid_incident' => $incident['uuid_incident'],
            'error' => $message,
        ];
    }
}
