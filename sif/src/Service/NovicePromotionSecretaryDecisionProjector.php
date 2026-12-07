<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * Internal UC-111 bridge: copy a SECRETARIAT DECISION to a previously staged
 * SIF JASOM operation. Invoke synchronously from an authenticated secretary
 * action AFTER the legacy update has committed, never from a public callback.
 *
 * Requirements before calling:
 * - The commercial_operation was created for the REAL enrollment while it was
 *   still pending validation. Its canonical participant PARTY_KEY and tax ID
 *   were resolved by the trusted enrollment/identity subsystem.
 * - $secretaryActor is the authenticated backend actor, not a browser value.
 * - The legacy database remains the authority for recent_titulat.VALIDAT.
 *
 * No cross-database atomicity is implied. Reversals must be propagated by a
 * separately audited action; neither a cron nor this class auto-denies.
 */
final class NovicePromotionSecretaryDecisionProjector
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public function projectDecision(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $uuidOperation,
        string $secretaryActor,
        ?\DateTimeImmutable $decidedAt = null
    ): array {
        if ($sifDb->inTransaction() || $legacyDb->inTransaction()) {
            throw new \LogicException('Decision projection requires committed WEB and its own SIF transaction.');
        }

        $secretaryActor = trim($secretaryActor);
        if ($uuidOperation === '' || $secretaryActor === '' || strlen($secretaryActor) > 100) {
            throw SifException::validation('Origin operation and authenticated actor are required.');
        }

        if (!$sifDb->beginTransaction()) {
            throw SifException::unavailable('Could not start secretary decision projection.');
        }
        try {
            $operation = $this->one(
                $sifDb,
                'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE,
                        STATUS, CREATED_AT, OPERATION_TYPE, CLASSIFICATION, PRICE_SNAPSHOT_JSON,
                        UUID_INTENT, UUID_PAYMENT, UUID_FACTURA
                 FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE',
                [$uuidOperation]
            );

            if ($operation === null
                || $operation['SOURCE_TYPE'] !== 'CURS'
                || $operation['PRODUCT_TYPE'] !== 'CURS'
                || !in_array($operation['STATUS'], ['PENDING_VALIDATION', 'READY_FOR_PAYMENT', 'PAYMENT_PENDING',
                    'INVOICED', 'PAID', 'COMPLETED', NoviceSecretaryOperationPolicy::REVIEW_COMPLETE], true)
            ) {
                throw SifException::conflict('A staged novice review operation is required.');
            }
            $administrative = NoviceSecretaryOperationPolicy::administrative($operation);
            $course = NoviceSecretaryOperationPolicy::course($operation['PRODUCT_CODE']);

            $enrollmentId = trim((string) $operation['SOURCE_ID']);
            if ($enrollmentId === '' || !ctype_digit($enrollmentId) || (int) $enrollmentId <= 0) {
                throw SifException::conflict('JASOM enrollment reference is missing.');
            }

            $legacy = $this->many(
                $legacyDb,
                'SELECT i.ID, i.CURS, i.DNI, r.VALIDAT
                 FROM inscripcions i
                 JOIN recent_titulat r ON r.ID_INSC = i.ID
                 WHERE i.ID = ?',
                [(int) $enrollmentId]
            );

            // Do not accept "1junk", scientific notation, NULL or booleans
            // as a secretary approval/rejection.
            $legacyStatus = count($legacy) === 1
                ? NovicePromotionLegacyStatus::fromDatabase($legacy[0]['VALIDAT'] ?? null)
                : null;
            if (count($legacy) !== 1
                || (string) $legacy[0]['CURS'] !== $course
                || !in_array($legacyStatus, [1, 2], true)
            ) {
                throw SifException::conflict('Legacy secretary decision must be recorded before projection.');
            }

            $participant = $this->many(
                $sifDb,
                "SELECT PARTY_KEY, NIF_CIF FROM commercial_operation_party
                 WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PARTICIPANT' FOR UPDATE",
                [$uuidOperation]
            );
            if (count($participant) !== 1
                || trim((string) $participant[0]['PARTY_KEY']) === ''
                || $this->normalizedIdentity((string) $participant[0]['NIF_CIF']) === ''
                || $this->normalizedIdentity((string) $participant[0]['NIF_CIF'])
                    !== $this->normalizedIdentity((string) $legacy[0]['DNI'])
            ) {
                throw SifException::conflict('Legacy enrollment and canonical SIF participant disagree.');
            }

            $approved = $legacyStatus === 1;
            $status = $approved ? 'VALIDATED' : 'REJECTED';

            $existing = $this->many(
                $sifDb,
                'SELECT UUID_VALIDATION, STATUS, SUBJECT_PARTY_KEY
                 FROM discount_validation
                 WHERE UUID_OPERATION = ? AND DISCOUNT_TYPE = ? FOR UPDATE',
                [$uuidOperation, NovicePromotionGrantService::VALIDATION_TYPE]
            );

            $decidedAt ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
            $timestamp = $decidedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $ruleSnapshot = json_encode([
                'rule' => $administrative ? 'UC111_MANUAL_REVIEW_V1' : NovicePromotionGrantService::RULE_VERSION,
                'legacy_decision_status' => $legacyStatus,
                'secretary_manual_review' => true,
                'origin_program' => $course,
                'not_an_origin_course_discount' => true,
                'promotion_eligible' => !$administrative,
                'source' => 'secretary_action_legacy_recent_titulat',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

            if ($existing !== []) {
                if (count($existing) !== 1
                    || (string) $existing[0]['SUBJECT_PARTY_KEY'] !== (string) $participant[0]['PARTY_KEY']
                ) {
                    throw SifException::conflict('A conflicting novice validation already exists.');
                }

                $existingStatus = (string) $existing[0]['STATUS'];
                if ($existingStatus === $status) {
                    NoviceSecretaryOperationPolicy::assertProjected($operation);

                    $this->commit($sifDb);
                    return [
                        'uuid_validation' => (string) $existing[0]['UUID_VALIDATION'],
                        'decision' => $status,
                        'idempotency_reused' => true,
                    ];
                }

                if ($existingStatus !== 'PENDING' || $operation['STATUS'] !== 'PENDING_VALIDATION') {
                    throw SifException::conflict('A conflicting novice decision was already projected.');
                }

                $uuidValidation = (string) $existing[0]['UUID_VALIDATION'];
                $updatedValidation = $sifDb->prepare(
                    'UPDATE discount_validation
                     SET STATUS = ?, RULE_VERSION = ?, RULE_SNAPSHOT_JSON = ?,
                         VALIDATED_AT = ?, VALIDATED_BY = ?, REJECTION_REASON = ?
                     WHERE UUID_VALIDATION = ? AND STATUS = ?'
                );
                if ($updatedValidation === false || !$updatedValidation->execute([
                    $status,
                    $administrative ? 'UC111_MANUAL_REVIEW_V1' : NovicePromotionGrantService::RULE_VERSION,
                    $ruleSnapshot,
                    $approved ? $timestamp : null,
                    $secretaryActor,
                    $approved ? null : 'SECRETARY_DENIED',
                    $uuidValidation,
                    'PENDING',
                ])) {
                    throw SifException::unavailable('Secretary validation update failed.');
                }
                if ($updatedValidation->rowCount() !== 1) {
                    throw SifException::conflict('Novice validation changed while recording secretary decision.');
                }
            } else {
                // Backward-compatible path for operations staged before the
                // PENDING validation lifecycle was introduced.
                if ($operation['STATUS'] !== 'PENDING_VALIDATION') {
                    throw SifException::conflict('Cannot project a new decision after opening payment.');
                }

                $uuidValidation = $this->uuids->generate();
                $this->execute(
                    $sifDb,
                    'INSERT INTO discount_validation
                     (UUID_VALIDATION, UUID_OPERATION, DISCOUNT_TYPE, SUBJECT_PARTY_KEY,
                      STATUS, RULE_VERSION, RULE_SNAPSHOT_JSON, REQUESTED_AT,
                      VALIDATED_AT, VALIDATED_BY, REJECTION_REASON, IDEMPOTENCY_KEY)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $uuidValidation,
                        $uuidOperation,
                        NovicePromotionGrantService::VALIDATION_TYPE,
                        (string) $participant[0]['PARTY_KEY'],
                        $status,
                        $administrative ? 'UC111_MANUAL_REVIEW_V1' : NovicePromotionGrantService::RULE_VERSION,
                        $ruleSnapshot,
                        (string) $operation['CREATED_AT'],
                        $approved ? $timestamp : null,
                        $secretaryActor,
                        $approved ? null : 'SECRETARY_DENIED',
                        'NOVICE|DECISION|' . $uuidOperation,
                    ]
                );
            }

            $updated = $sifDb->prepare($administrative
                ? "UPDATE commercial_operation
                   SET STATUS = 'REVIEW_COMPLETED', CLASSIFICATION = 'NON_BILLABLE',
                       CLASSIFICATION_REASON = 'NOVICE_REVIEW_ONLY'
                   WHERE UUID_OPERATION = ? AND STATUS = 'PENDING_VALIDATION'"
                : "UPDATE commercial_operation
                 SET STATUS = 'READY_FOR_PAYMENT',
                     CLASSIFICATION = 'BILLABLE',
                     CLASSIFICATION_REASON = 'NOVICE_DECIDED'
                 WHERE UUID_OPERATION = ? AND STATUS = 'PENDING_VALIDATION'"
            );
            if ($updated === false || !$updated->execute([$uuidOperation])) {
                throw SifException::unavailable('Secretary operation update failed.');
            }
            if ($updated->rowCount() !== 1) {
                throw SifException::conflict('JASOM state changed while recording secretary decision.');
            }

            $this->commit($sifDb);
            return [
                'uuid_validation' => $uuidValidation,
                'decision' => $status,
                'idempotency_reused' => false,
            ];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    private function normalizedIdentity(string $identity): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($identity)));
    }

    private function one(\PDO $db, string $sql, array $parameters): ?array
    {
        $rows = $this->many($db, $sql, $parameters);
        if (count($rows) > 1) {
            throw SifException::conflict('Ambiguous secretary operation source.');
        }
        return $rows[0] ?? null;
    }

    private function many(\PDO $db, string $sql, array $parameters): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($parameters)) {
            throw SifException::unavailable('Secretary projection source read failed.');
        }
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function execute(\PDO $db, string $sql, array $parameters): void
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($parameters)) {
            throw SifException::unavailable('Secretary projection write failed.');
        }
    }

    private function commit(\PDO $db): void
    {
        if (!$db->commit()) {
            throw SifException::unavailable('Secretary projection commit outcome requires review.');
        }
    }
}
