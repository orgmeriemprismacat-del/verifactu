<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{FiscalQueueRepository, IncidentRepository, OperationalEventRepository};

final class AeatReviewReconciliationService
{
    public function __construct(
        private TransactionRunner $transactions,
        private FiscalQueueRepository $queue,
        private IncidentRepository $incidents
    ) {
    }

    public function reconcile(
        int $queueId,
        string $attemptUuid,
        string $actorId,
        ?string $actorRole = null
    ): array {
        $attemptUuid = strtolower(trim($attemptUuid));
        $actorId = trim($actorId);
        $actorRole = $actorRole === null ? null : strtoupper(trim($actorRole));

        if ($queueId <= 0) {
            throw SifException::validation('Invalid AEAT queue id');
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $attemptUuid) !== 1) {
            throw SifException::validation('Invalid AEAT attempt uuid');
        }
        if ($actorId === '' || mb_strlen($actorId, 'UTF-8') > 120) {
            throw SifException::validation('Invalid reconciliation actor');
        }
        if ($actorRole !== null && ($actorRole === '' || mb_strlen($actorRole, 'UTF-8') > 80)) {
            throw SifException::validation('Invalid reconciliation actor role');
        }

        return $this->transactions->run(function (\PDO $db) use (
            $queueId,
            $attemptUuid,
            $actorId,
            $actorRole
        ): array {
            $item = $this->queue->reviewForUpdate($db, $queueId);

            $attempt = $db->prepare(
                'SELECT UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT, ENDPOINT_CODE,
                        RELEASE_ID, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256,
                        EVIDENCE_HTTP_STATUS, RESPONSE_JSON,
                        RESPONSE_CSV, RESPONSE_CODE, STATUS, ERROR_CODE, ERROR_DETAIL,
                        STARTED_AT, FINISHED_AT
                 FROM aeat_submission_attempt
                 WHERE UUID_ATTEMPT = ? AND FISCAL_QUEUE_ID = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $attempt->execute([$attemptUuid, $queueId]);
            $row = $attempt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                throw SifException::notFound('AEAT submission attempt not found for review job');
            }

            $latestAttemptNo = (int) $db->query(
                'SELECT COALESCE(MAX(ATTEMPT_NO), 0) FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = ' . (int) $queueId
            )->fetchColumn();
            if ((int) $row['ATTEMPT_NO'] !== $latestAttemptNo) {
                throw SifException::conflict('Only the latest AEAT submission attempt can reconcile a review job');
            }

            $remoteStatus = strtoupper((string) $row['STATUS']);
            if (!in_array($remoteStatus, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
                throw SifException::conflict('AEAT review cannot be reconciled without a persisted terminal remote result');
            }

            $response = json_decode((string) ($row['RESPONSE_JSON'] ?? ''), true);
            if (!is_array($response)) {
                throw SifException::conflict('AEAT review attempt has no usable persisted response');
            }

            // A persisted terminal status must not contradict its parsed AEAT line.
            AeatTerminalResponseConsistency::assertConsistent($row, $response);

            $environment = strtolower(trim((string) ($row['ENVIRONMENT'] ?? '')));
            $releaseId = trim((string) ($row['RELEASE_ID'] ?? ''));
            if ((string) ($row['ENDPOINT_CODE'] ?? '') !== 'AEAT_WORKER'
                || ($environment === 'preproduction' && $releaseId !== '')
                || ($environment === 'production'
                    && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D', $releaseId) !== 1)
                || !in_array($environment, ['preproduction', 'production'], true)
            ) {
                throw SifException::conflict(
                    'AEAT review attempt transport ledger is inconsistent'
                );
            }

            $evidenceId = trim((string) ($row['EVIDENCE_ID'] ?? ''));
            $evidenceHash = strtolower(trim((string) ($row['EVIDENCE_RESPONSE_SHA256'] ?? '')));
            $evidenceHttpStatus = $row['EVIDENCE_HTTP_STATUS'] ?? null;
            if (preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{24}$/D', $evidenceId) !== 1
                || preg_match('/^[a-f0-9]{64}$/D', $evidenceHash) !== 1
                || (int) $evidenceHttpStatus !== 200
                || !hash_equals($evidenceId, trim((string) ($response['evidence_id'] ?? '')))
                || !hash_equals(
                    $evidenceHash,
                    strtolower(trim((string) ($response['response_sha256'] ?? '')))
                )
                || (int) ($response['evidence_http_status'] ?? 0) !== 200
            ) {
                throw SifException::conflict(
                    'AEAT review terminal result is missing its anchored response evidence'
                );
            }

            $payload = json_decode((string) ($item['PAYLOAD_JSON'] ?? ''), true);
            if (!is_array($payload)
                || !isset($payload['fiscal_order'])
                || !isset($payload['aeat'])
                || !is_array($payload['aeat'])) {
                throw SifException::conflict('AEAT review queue payload is incomplete');
            }

            $requestXml = (new XmlCodec())->request($payload['aeat']);
            $requestHash = hash('sha256', $requestXml);
            if (!hash_equals((string) $row['REQUEST_HASH'], $requestHash)) {
                throw SifException::conflict('AEAT review attempt request hash does not match the immutable fiscal payload');
            }

            AeatReconciliationRecordGuard::assertBound($db, $this->queue, $item, $row, $payload);

            $this->queue->reconcileReview(
                $db,
                $item,
                $remoteStatus,
                $response,
                $requestXml
            );

            $this->incidents->resolveAeatQueueReview($db, (string) $item['UUID_FACTURA'], $queueId);
            (new OperationalEventRepository(new UuidGenerator()))->append($db, [
                'operation_type' => 'AEAT_RECONCILE',
                'source_type' => 'FISCAL_QUEUE',
                'source_id' => (string) $queueId,
                'uuid_factura' => (string) $item['UUID_FACTURA'],
                'uuid_payment' => null,
                'fiscal_impact' => 'STATE_UPDATE',
                'economic_impact' => 'NONE',
                'status' => 'COMPLETED',
                'reason_code' => 'AEAT_RECONCILED',
                'before_snapshot' => [
                    'queue_status' => 'REVIEW',
                    'attempt_uuid' => $attemptUuid,
                    'attempt_status' => $remoteStatus,
                    'environment' => $environment,
                    'release_id' => $releaseId !== '' ? $releaseId : null,
                    'evidence_id' => $evidenceId,
                    'evidence_response_sha256' => $evidenceHash,
                ],
                'after_snapshot' => [
                    'queue_status' => 'SENT',
                    'aeat_status' => $remoteStatus,
                ],
                'actor_type' => 'USER',
                'actor_id' => $actorId,
                'actor_role' => $actorRole,
                'source_channel' => 'INTRANET',
                'correlation_id' => 'AEAT-RECONCILE:' . $queueId . ':' . $attemptUuid,
                'occurred_at' => (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            ]);

            return [
                'ok' => true,
                'queue_id' => $queueId,
                'attempt_uuid' => $attemptUuid,
                'queue_status' => 'SENT',
                'aeat_status' => $remoteStatus,
                'reconciled_without_resend' => true,
            ];
        });
    }
}
