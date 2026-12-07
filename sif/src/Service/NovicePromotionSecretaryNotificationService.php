<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * INTERNAL UC-111 A111-03: enqueue the two secretary-decision notifications
 * only after legacy and SIF both expose the SAME committed JASOM decision.
 *
 * No SMTP, web controller, legacy mutation or production wiring is supplied.
 * Cross-database reads are not an atomic distributed transaction: a durable
 * coordinator/reconciler and an explicitly approved cutover are still needed.
 */
final class NovicePromotionSecretaryNotificationService
{
    public function __construct(
        private NotificationOutboxRepository $outbox,
        private NovicePromotionSecretaryNotificationPlan $plan,
        private string $secretaryEmail
    ) {
    }

    public function enqueueConfirmedDecision(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $uuidOperation
    ): array {
        if ($sifDb->inTransaction() || $legacyDb->inTransaction()) {
            throw new \LogicException('Secretary notification requires committed WEB and its own SIF transaction.');
        }

        $uuidOperation = strtolower(trim($uuidOperation));
        if ($uuidOperation === '') {
            throw SifException::validation('A staged JASOM operation is required for secretary notification.');
        }

        if (!$sifDb->beginTransaction()) {
            throw SifException::unavailable('Could not start secretary notification enqueue.');
        }
        try {
            // Lock the operation and validation against concurrent notification
            // attempts. The outbox enforces UNIQUE idempotency across workers.
            $sifRows = $this->many(
                $sifDb,
                "SELECT op.SOURCE_TYPE, op.SOURCE_ID, op.PRODUCT_TYPE, op.PRODUCT_CODE,
                        op.STATUS AS OPERATION_STATUS, op.OPERATION_TYPE, op.CLASSIFICATION,
                        op.PRICE_SNAPSHOT_JSON, op.UUID_INTENT, op.UUID_PAYMENT, op.UUID_FACTURA,
                        dv.STATUS AS DECISION_STATUS, dv.SUBJECT_PARTY_KEY,
                        cp.PARTY_KEY, cp.NIF_CIF
                 FROM commercial_operation op
                 JOIN discount_validation dv
                   ON dv.UUID_OPERATION = op.UUID_OPERATION
                  AND dv.DISCOUNT_TYPE = 'NOVICE_TEACHER'
                 JOIN commercial_operation_party cp
                   ON cp.UUID_OPERATION = op.UUID_OPERATION
                  AND cp.PARTY_ROLE = 'PARTICIPANT'
                 WHERE op.UUID_OPERATION = ? FOR UPDATE",
                [$uuidOperation]
            );

            if (count($sifRows) !== 1) {
                throw SifException::conflict('Exactly one projected JASOM operation and participant are required.');
            }

            $sif = $sifRows[0];
            $idRaw = trim((string) $sif['SOURCE_ID']);
            if ((string) $sif['SOURCE_TYPE'] !== 'CURS'
                || (string) $sif['PRODUCT_TYPE'] !== 'CURS'
                || $idRaw === ''
                || !ctype_digit($idRaw)
                || (int) $idRaw < 1
                || !in_array((string) $sif['DECISION_STATUS'], ['VALIDATED', 'REJECTED'], true)
                || trim((string) $sif['PARTY_KEY']) === ''
                || (string) $sif['PARTY_KEY'] !== (string) $sif['SUBJECT_PARTY_KEY']
            ) {
                throw SifException::conflict('JASOM decision has not been consistently projected.');
            }
            NoviceSecretaryOperationPolicy::assertProjected($sif);

            $legacyRows = $this->many(
                $legacyDb,
                'SELECT i.ID, i.CURS, i.DNI, i.CORREU, r.VALIDAT
                 FROM inscripcions i
                 JOIN recent_titulat r ON r.ID_INSC = i.ID
                 WHERE i.ID = ?',
                [(int) $idRaw]
            );

            $legacyStatus = count($legacyRows) === 1
                ? NovicePromotionLegacyStatus::fromDatabase($legacyRows[0]['VALIDAT'] ?? null)
                : null;
            if (count($legacyRows) !== 1
                || (string) $legacyRows[0]['CURS'] !== (string) $sif['PRODUCT_CODE']
                || !in_array($legacyStatus, [1, 2], true)
                || $this->identity((string) $legacyRows[0]['DNI']) === ''
                || $this->identity((string) $legacyRows[0]['DNI'])
                    !== $this->identity((string) $sif['NIF_CIF'])
                || ($legacyStatus === 1 ? 'VALIDATED' : 'REJECTED')
                    !== (string) $sif['DECISION_STATUS']
            ) {
                throw SifException::conflict('Legacy secretary decision, holder or SIF projection disagree.');
            }

            // Deliberately no email body or raw address is persisted in the
            // outbox; a separate private resolver must verify recipient hash.
            $messages = $this->plan->build(
                $uuidOperation,
                (int) $idRaw,
                (string) $sif['DECISION_STATUS'],
                (string) $legacyRows[0]['CORREU'],
                $this->secretaryEmail,
                (string) $sif['PRODUCT_CODE']
            );

            $results = [];
            foreach ($messages as $message) {
                $queued = $this->outbox->enqueue($sifDb, $message);
                $results[] = [
                    'recipient_type' => $message['recipient_type'],
                    'uuid_notification' => $queued['uuid_notification'],
                    'status' => $queued['status'],
                    'idempotency_reused' => $queued['idempotency_reused'],
                ];
            }

            if (!$sifDb->commit()) {
                throw SifException::unavailable('Secretary notification commit outcome requires review.');
            }
            return ['decision' => (string) $sif['DECISION_STATUS'], 'notifications' => $results];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    private function many(\PDO $db, string $query, array $params): array
    {
        $stmt = $db->prepare($query);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('Secretary notification source read failed.');
        }
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function identity(string $value): string
    {
        return strtoupper((string) preg_replace('/[\\s.\\-]+/u', '', trim($value)));
    }
}
