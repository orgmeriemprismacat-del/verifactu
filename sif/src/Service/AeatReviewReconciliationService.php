<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{FiscalQueueRepository, IncidentActionRepository, IncidentRepository, OperationalEventRepository};

final class AeatReviewReconciliationService
{
    private IncidentActionRepository $incidentActions;

    public function __construct(
        private TransactionRunner $transactions,
        private FiscalQueueRepository $queue,
        private IncidentRepository $incidents,
        ?IncidentActionRepository $incidentActions = null
    ) {
        $this->incidentActions = $incidentActions ?? new IncidentActionRepository();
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
                'SELECT UUID_ATTEMPT, FISCAL_QUEUE_ID, ATTEMPT_NO, REQUEST_HASH, RESPONSE_JSON,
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

            $this->queue->reconcileReview(
                $db,
                $item,
                $remoteStatus,
                $response,
                $requestXml
            );

            $reviewIncidents = $this->incidents->aeatQueueReviewIncidentsForUpdate(
                $db,
                (string) $item['UUID_FACTURA'],
                $queueId
            );
            foreach ($reviewIncidents as $incident) {
                $incidentId = (int) ($incident['ID'] ?? 0);
                if ($incidentId < 1) {
                    continue;
                }

                $correlationId = 'AEAT-RECONCILE:' . $queueId . ':' . $attemptUuid;
                $action = $this->incidentActions->append($db, [
                    'incident_id' => $incidentId,
                    'action_type' => 'RESOLVE',
                    'previous_status' => (string) ($incident['ESTAT'] ?? 'OPEN'),
                    'new_status' => 'RESOLVED',
                    'severity' => (string) ($incident['SEVERITY'] ?? 'HIGH'),
                    'assignee_id' => $incident['ASSIGNED_TO'] ?? null,
                    'actor_id' => $actorId,
                    'actor_role' => $actorRole,
                    'reason_code' => 'AEAT_RECONCILED',
                    'details' => 'AEAT queue reconciled without resend',
                    'evidence' => [
                        'queue_id' => $queueId,
                        'attempt_uuid' => $attemptUuid,
                        'remote_status' => $remoteStatus,
                    ],
                    'correlation_id' => $correlationId,
                    'idempotency_key' => 'AEAT|RECONCILE|INCIDENT:' . $incidentId
                        . '|ATTEMPT:' . $attemptUuid,
                ]);

                if ($action['reused']) {
                    throw SifException::conflict(
                        'AEAT reconciliation action belongs to a previous incident lifecycle cycle'
                    );
                }

                $this->incidents->updateLifecycle(
                    $db,
                    $incidentId,
                    'RESOLVED',
                    (string) ($incident['SEVERITY'] ?? 'HIGH'),
                    $incident['ASSIGNED_TO'] ?? null,
                    (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
                        ->format('Y-m-d H:i:s.u'),
                    'AEAT queue reconciled without resend',
                    'Persisted terminal AEAT result reconciled against immutable request hash'
                );
            }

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
                'resolved_incidents' => count($reviewIncidents),
            ];
        });
    }
}
