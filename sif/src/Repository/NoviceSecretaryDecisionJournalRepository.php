<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NovicePromotionLegacyStatus;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;
use Prisma\Sif\Service\NoviceSecretaryOperationPolicy;

/**
 * UC-111: durable, fail-closed journal of OBSERVED secretary decision phases.
 * It never writes the legacy decision, invokes the projector or sends mail.
 * Each checkpoint re-reads the corresponding authoritative database state.
 *
 * Every method owns a SIF transaction and must not be nested in another.
 * Cross-database reads are NOT a distributed transaction.
 */
final class NoviceSecretaryDecisionJournalRepository
{
    public function __construct(
        private UuidGenerator $uuids,
        private NoviceSecretaryDecisionJournalPolicy $policy
    ) {
    }

    public function begin(
        \PDO $sifDb,
        string $requestId,
        string $uuidOperation,
        int $idInsc,
        int $desiredValidat,
        string $actorId
    ): array {
        $requestId = NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($requestId);
        $uuidOperation = strtolower(trim($uuidOperation));
        $actorId = trim($actorId);
        if ($requestId === '' || strlen($requestId) > 120
            || $actorId === '' || strlen($actorId) > 100
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidOperation)
            || $idInsc < 1 || !in_array($desiredValidat, [1, 2], true)
        ) {
            throw SifException::validation('Invalid durable JASOM secretary request.');
        }

        $fingerprint = $this->fingerprint($requestId, $uuidOperation, $idInsc, $desiredValidat, $actorId);

        return $this->transaction($sifDb, function () use (
            $sifDb, $requestId, $uuidOperation, $idInsc,
            $desiredValidat, $actorId, $fingerprint
        ): array {
            $existing = $this->one(
                $sifDb,
                'SELECT * FROM novice_secretary_decision_journal
                 WHERE ID_INSC = ? FOR UPDATE',
                [$idInsc]
            );
            if ($existing === null) {
                $existing = $this->one(
                    $sifDb,
                    'SELECT * FROM novice_secretary_decision_journal
                     WHERE REQUEST_ID = ? OR UUID_OPERATION = ? FOR UPDATE',
                    [$requestId, $uuidOperation]
                );
            }
            if ($existing !== null) {
                $this->assertSame($existing, $fingerprint);
                return $this->summary($existing, true);
            }

            $op = $this->one(
                $sifDb,
                'SELECT SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, STATUS,
                        OPERATION_TYPE, CLASSIFICATION, PRICE_SNAPSHOT_JSON, UUID_INTENT, UUID_PAYMENT, UUID_FACTURA
                 FROM commercial_operation
                 WHERE UUID_OPERATION = ? FOR UPDATE',
                [$uuidOperation]
            );
            if ($op === null || (string) $op['SOURCE_TYPE'] !== 'CURS'
                || (string) $op['PRODUCT_TYPE'] !== 'CURS'
                || (string) $op['SOURCE_ID'] !== (string) $idInsc
                || (string) $op['STATUS'] !== 'PENDING_VALIDATION'
            ) {
                throw SifException::conflict('An existing pending JASOM operation is required.');
            }
            NoviceSecretaryOperationPolicy::administrative($op);

            try {
                $this->exec(
                    $sifDb,
                    'INSERT INTO novice_secretary_decision_journal
                     (UUID_JOURNAL, REQUEST_ID, UUID_OPERATION, ID_INSC,
                      DESIRED_VALIDAT, ACTOR_ID, REQUEST_FINGERPRINT, STATE)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $this->uuids->generate(), $requestId, $uuidOperation,
                        $idInsc, $desiredValidat, $actorId, $fingerprint, 'REQUESTED',
                    ]
                );
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                $raced = $this->one(
                    $sifDb,
                    'SELECT * FROM novice_secretary_decision_journal
                     WHERE ID_INSC = ? OR REQUEST_ID = ? OR UUID_OPERATION = ? FOR UPDATE',
                    [$idInsc, $requestId, $uuidOperation]
                );
                if ($raced === null) {
                    throw $exception;
                }
                $this->assertSame($raced, $fingerprint);
                return $this->summary($raced, true);
            }

            $created = $this->load($sifDb, $requestId);
            if ($created === null) {
                throw new \RuntimeException('Durable JASOM decision journal insert was not visible.');
            }
            return $this->summary($created, false);
        });
    }

    public function confirmLegacy(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $requestId,
        string $actorId
    ): array {
        $requestId = NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($requestId);
        $this->assertCommittedLegacy($legacyDb);
        return $this->transaction($sifDb, function () use ($sifDb, $legacyDb, $requestId, $actorId): array {
            $row = $this->owned($sifDb, $requestId, $actorId);
            $status = $this->matchingLegacyStatus($sifDb, $legacyDb, $row);
            if ($status !== (int) $row['DESIRED_VALIDAT']) {
                throw SifException::conflict('Legacy JASOM decision is pending or differs from the journal.');
            }

            if ($this->policy->shouldAdvance((string) $row['STATE'], 'LEGACY_COMMITTED')) {
                $this->exec(
                    $sifDb,
                    "UPDATE novice_secretary_decision_journal
                     SET STATE = 'LEGACY_COMMITTED', LEGACY_OBSERVED_VALIDAT = ?,
                         LEGACY_CONFIRMED_AT = CURRENT_TIMESTAMP(6),
                         LAST_CHECKED_AT = CURRENT_TIMESTAMP(6)
                     WHERE REQUEST_ID = ? AND STATE = 'REQUESTED'",
                    [$status, $requestId]
                );
            }
            return $this->summary($this->loadRequired($sifDb, $requestId), false);
        });
    }

    public function confirmProjection(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $requestId,
        string $actorId
    ): array {
        $requestId = NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($requestId);
        $this->assertCommittedLegacy($legacyDb);
        return $this->transaction($sifDb, function () use ($sifDb, $legacyDb, $requestId, $actorId): array {
            $row = $this->owned($sifDb, $requestId, $actorId);
            $desired = (int) $row['DESIRED_VALIDAT'];
            if ($this->matchingLegacyStatus($sifDb, $legacyDb, $row) !== $desired) {
                throw SifException::conflict('Legacy decision drift requires manual review.');
            }

            $expected = $this->assertSifProjected($sifDb, $row);

            if ($this->policy->shouldAdvance((string) $row['STATE'], 'SIF_PROJECTED')) {
                $this->exec(
                    $sifDb,
                    "UPDATE novice_secretary_decision_journal
                     SET STATE = 'SIF_PROJECTED', SIF_OBSERVED_DECISION = ?,
                         SIF_CONFIRMED_AT = CURRENT_TIMESTAMP(6),
                         LAST_CHECKED_AT = CURRENT_TIMESTAMP(6)
                     WHERE REQUEST_ID = ? AND STATE = 'LEGACY_COMMITTED'",
                    [$expected, $requestId]
                );
            }
            return $this->summary($this->loadRequired($sifDb, $requestId), false);
        });
    }

    public function confirmOutbox(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $requestId,
        string $actorId,
        string $secretaryEmail
    ): array {
        $requestId = NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($requestId);
        $this->assertCommittedLegacy($legacyDb);
        // The secretary address must come from trusted server configuration,
        // never a browser-controlled field. Both recipient hashes are checked.
        $secretaryHash = $this->normalizedEmailHash($secretaryEmail);
        return $this->transaction($sifDb, function () use ($sifDb, $legacyDb, $requestId, $actorId, $secretaryHash): array {
            $row = $this->owned($sifDb, $requestId, $actorId);
            $desired = (int) $row['DESIRED_VALIDAT'];
            if ($this->matchingLegacyStatus($sifDb, $legacyDb, $row) !== $desired) {
                throw SifException::conflict('Legacy decision drift forbids outbox checkpoint.');
            }

            // Re-read SIF and legacy even on replay: a drifted decision must
            // never authorize notification checkpoint or appear as safe.
            $this->assertSifProjected($sifDb, $row);

            // Do not permit notification checkpoint without prior verification.
            $willAdvance = $this->policy->shouldAdvance((string) $row['STATE'], 'OUTBOX_QUEUED');
            $expected = $this->policy->statusForLegacy($desired);
            $operation = strtolower((string) $row['UUID_OPERATION']);
            $prefix = 'NOTIFY|UC111|DECISION|' . $operation . '|';

            // Resolve the current student address from the trusted WEB
            // enrollment, never from the client or unverified outbox payload.
            $emailRows = $this->many(
                $legacyDb,
                "SELECT i.CORREU, i.CURS
                 FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC = i.ID
                 WHERE i.ID = ? LIMIT 2",
                [(int) $row['ID_INSC']]
            );
            if (count($emailRows) !== 1) {
                throw SifException::conflict('JASOM student email source is missing or ambiguous.');
            }
            $studentHash = $this->normalizedEmailHash((string) $emailRows[0]['CORREU']);
            $course = NoviceSecretaryOperationPolicy::course($emailRows[0]['CURS'] ?? null);
            $expectedHashes = ['ALUMNE' => $studentHash, 'SECRETARIA' => $secretaryHash];
            $expectedResolution = [
                'ALUMNE' => NoviceSecretaryOperationPolicy::recipientResolution($course, 'ALUMNE'),
                'SECRETARIA' => 'CONFIGURED_SECRETARY_EMAIL_HASH',
            ];

            $messages = $this->many(
                $sifDb,
                'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, RECIPIENT_TYPE,
                        RECIPIENT_HASH, TEMPLATE_CODE, TEMPLATE_VERSION,
                        STATUS, CORRELATION_ID, PAYLOAD_JSON
                 FROM notification_outbox
                 WHERE IDEMPOTENCY_KEY IN (?, ?) FOR UPDATE',
                [$prefix . 'ALUMNE', $prefix . 'SECRETARIA']
            );
            if (count($messages) !== 2) {
                throw SifException::conflict('Both validated secretary messages must already be in the outbox.');
            }

            $byRecipient = [];
            foreach ($messages as $message) {
                $type = (string) $message['RECIPIENT_TYPE'];
                $payload = json_decode((string) $message['PAYLOAD_JSON'], true);
                // Confirm EXACTLY the documented email intent. A producer
                // must not hide PII, delivery instructions or alternate
                // recipients in additional fields that the SMTP gate later
                // rejects. This matches NoviceSecretaryOutboxDeliveryGate.
                $expectedPayload = [
                    'source_type' => 'CURS',
                    'course_code' => $course,
                    'inscription_id' => (int) $row['ID_INSC'],
                    'decision' => $expected,
                    'recipient_resolution' => $expectedResolution[$type] ?? null,
                    'contains_secret_or_code' => false,
                ];
                if (is_array($payload)) {
                    ksort($payload, SORT_STRING);
                }
                ksort($expectedPayload, SORT_STRING);
                if (!in_array($type, ['ALUMNE', 'SECRETARIA'], true)
                    || isset($byRecipient[$type])
                    || (string) $message['IDEMPOTENCY_KEY'] !== $prefix . $type
                    || (string) $message['TEMPLATE_CODE'] !== 'NOVICE_DECISION_' . $expected . '_' . $type
                    || (string) $message['TEMPLATE_VERSION'] !== 'v1'
                    || !hash_equals($expectedHashes[$type], strtolower((string) $message['RECIPIENT_HASH']))
                    || ($willAdvance && (string) $message['STATUS'] !== 'PENDING')
                    || (string) $message['CORRELATION_ID'] !== 'NOVICE|DECISION|' . $operation
                    || !is_array($payload)
                    || (string) ($payload['decision'] ?? '') !== $expected
                    || (int) ($payload['inscription_id'] ?? 0) !== (int) $row['ID_INSC']
                    || (string) ($payload['source_type'] ?? '') !== 'CURS'
                    || (string) ($payload['course_code'] ?? '') !== $course
                    || (string) ($payload['recipient_resolution'] ?? '') !== $expectedResolution[$type]
                    || ($payload['contains_secret_or_code'] ?? null) !== false
                    || $payload !== $expectedPayload
                ) {
                    throw SifException::conflict('Outbox message does not match JASOM decision checkpoint.');
                }
                $byRecipient[$type] = (string) $message['UUID_NOTIFICATION'];
            }

            if ($willAdvance) {
                $this->exec(
                    $sifDb,
                    "UPDATE novice_secretary_decision_journal
                     SET STATE = 'OUTBOX_QUEUED', STUDENT_UUID_NOTIFICATION = ?,
                         SECRETARY_UUID_NOTIFICATION = ?,
                         STUDENT_RECIPIENT_HASH = ?, SECRETARY_RECIPIENT_HASH = ?,
                         OUTBOX_CONFIRMED_AT = CURRENT_TIMESTAMP(6),
                         LAST_CHECKED_AT = CURRENT_TIMESTAMP(6)
                     WHERE REQUEST_ID = ? AND STATE = 'SIF_PROJECTED'",
                    [$byRecipient['ALUMNE'], $byRecipient['SECRETARIA'],
                     $studentHash, $secretaryHash, $requestId]
                );
            }
            return $this->summary($this->loadRequired($sifDb, $requestId), false);
        });
    }

    public function requireManualReview(
        \PDO $sifDb,
        string $requestId,
        string $actorId,
        string $reason
    ): array {
        $requestId = NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($requestId);
        $reason = strtoupper(trim($reason));
        if (!preg_match('/^[A-Z0-9_]{3,120}$/D', $reason)) {
            throw SifException::validation('Use a non-sensitive review reason code.');
        }
        return $this->transaction($sifDb, function () use ($sifDb, $requestId, $actorId, $reason): array {
            $row = $this->owned($sifDb, $requestId, $actorId);
            if ((string) $row['STATE'] === 'REVIEW_REQUIRED') {
                if ((string) $row['REVIEW_REASON'] !== $reason) {
                    throw SifException::conflict('Manual review reason cannot be silently overwritten.');
                }
            } else {
                $this->exec(
                    $sifDb,
                    "UPDATE novice_secretary_decision_journal
                     SET STATE = 'REVIEW_REQUIRED', REVIEW_REASON = ?,
                         LAST_CHECKED_AT = CURRENT_TIMESTAMP(6)
                     WHERE REQUEST_ID = ?",
                    [$reason, $requestId]
                );
            }
            return $this->summary($this->loadRequired($sifDb, $requestId), false);
        });
    }

    public function findOpen(\PDO $db, int $limit = 100): array
    {
        if ($limit < 1 || $limit > 500) {
            throw SifException::validation('Invalid secretary journal reconciliation limit.');
        }
        $stmt = $db->prepare(
            "SELECT REQUEST_ID, UUID_OPERATION, ID_INSC, DESIRED_VALIDAT, ACTOR_ID, STATE
             FROM novice_secretary_decision_journal
             WHERE STATE IN ('REQUESTED', 'LEGACY_COMMITTED', 'SIF_PROJECTED')
             ORDER BY REQUESTED_AT, UUID_JOURNAL
             LIMIT ?"
        );
        if ($stmt === false || !$stmt->bindValue(1, $limit, \PDO::PARAM_INT) || !$stmt->execute()) {
            throw SifException::unavailable('Secretary journal candidate read failed.');
        }
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function assertSifProjected(\PDO $sifDb, array $row): string
    {
        $expected = $this->policy->statusForLegacy((int) $row['DESIRED_VALIDAT']);
        $sifRows = $this->many(
            $sifDb,
            "SELECT op.SOURCE_TYPE, op.SOURCE_ID, op.PRODUCT_CODE, op.PRODUCT_TYPE,
                    op.STATUS AS OPERATION_STATUS, op.OPERATION_TYPE, op.CLASSIFICATION,
                    op.PRICE_SNAPSHOT_JSON, op.UUID_INTENT, op.UUID_PAYMENT, op.UUID_FACTURA,
                    dv.STATUS AS DECISION_STATUS,
                    dv.SUBJECT_PARTY_KEY, cp.PARTY_KEY
             FROM commercial_operation op
             JOIN discount_validation dv ON dv.UUID_OPERATION = op.UUID_OPERATION
               AND dv.DISCOUNT_TYPE = 'NOVICE_TEACHER'
             JOIN commercial_operation_party cp ON cp.UUID_OPERATION = op.UUID_OPERATION
               AND cp.PARTY_ROLE = 'PARTICIPANT'
             WHERE op.UUID_OPERATION = ? FOR UPDATE",
            [(string) $row['UUID_OPERATION']]
        );
        if (count($sifRows) !== 1
            || (string) $sifRows[0]['SOURCE_TYPE'] !== 'CURS'
            || (string) $sifRows[0]['PRODUCT_TYPE'] !== 'CURS'
            || (string) $sifRows[0]['SOURCE_ID'] !== (string) $row['ID_INSC']
            || (string) $sifRows[0]['DECISION_STATUS'] !== $expected
            || trim((string) $sifRows[0]['PARTY_KEY']) === ''
            || (string) $sifRows[0]['PARTY_KEY'] !== (string) $sifRows[0]['SUBJECT_PARTY_KEY']
        ) {
            throw SifException::conflict('SIF has not projected the same JASOM decision.');
        }
        NoviceSecretaryOperationPolicy::assertProjected($sifRows[0]);
        return $expected;
    }

    /**
     * Verify the current WEB enrollment and canonical SIF participant before
     * each checkpoint, even on retry. Cross-DB reads are not atomic.
     */
    private function matchingLegacyStatus(\PDO $sifDb, \PDO $legacyDb, array $journal): int
    {
        $rows = $this->many(
            $legacyDb,
            "SELECT r.VALIDAT, i.DNI, i.CURS
             FROM recent_titulat r JOIN inscripcions i ON i.ID = r.ID_INSC
             WHERE r.ID_INSC = ? LIMIT 2",
            [(int) $journal['ID_INSC']]
        );
        if (count($rows) !== 1) {
            throw SifException::conflict('A unique JASOM novice decision is required.');
        }
        // Check the uncast WEB value before either checkpoint may proceed.
        $legacyStatus = NovicePromotionLegacyStatus::fromDatabase($rows[0]['VALIDAT'] ?? null);

        $participant = $this->many(
            $sifDb,
            "SELECT cp.PARTY_KEY, cp.NIF_CIF, op.PRODUCT_CODE, op.SOURCE_ID
             FROM commercial_operation_party cp
             JOIN commercial_operation op ON op.UUID_OPERATION=cp.UUID_OPERATION
             WHERE cp.UUID_OPERATION = ? AND cp.PARTY_ROLE = 'PARTICIPANT'",
            [(string) $journal['UUID_OPERATION']]
        );
        if (count($participant) !== 1
            || (string) $participant[0]['PRODUCT_CODE'] !== (string) $rows[0]['CURS']
            || (string) $participant[0]['SOURCE_ID'] !== (string) $journal['ID_INSC']
            || trim((string) $participant[0]['PARTY_KEY']) === ''
            || $this->normalizedIdentity((string) $participant[0]['NIF_CIF']) === ''
            || $this->normalizedIdentity((string) $participant[0]['NIF_CIF'])
                !== $this->normalizedIdentity((string) $rows[0]['DNI'])
        ) {
            throw SifException::conflict('JASOM legacy enrollment and SIF participant identity disagree.');
        }
        return $legacyStatus;
    }

    private function normalizedEmailHash(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::conflict('Verified JASOM notification recipient is required.');
        }
        return hash('sha256', $email);
    }

    private function normalizedIdentity(string $identity): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($identity)));
    }

    private function owned(\PDO $db, string $requestId, string $actorId): array
    {
        // Revalidate on every replay/phase transition, not only first POST.
        $requestId = NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($requestId);
        $actorId = trim($actorId);
        if ($requestId === '' || $actorId === '') {
            throw SifException::validation('Secretary journal request and actor are required.');
        }
        $row = $this->one(
            $db,
            'SELECT * FROM novice_secretary_decision_journal
             WHERE REQUEST_ID = ? FOR UPDATE',
            [$requestId]
        );
        if ($row === null) {
            throw SifException::conflict('Secretary decision journal entry does not exist.');
        }
        if ((string) $row['ACTOR_ID'] !== $actorId) {
            throw SifException::forbidden('Secretary decision journal belongs to another actor.');
        }
        return $row;
    }

    private function fingerprint(
        string $requestId,
        string $uuidOperation,
        int $idInsc,
        int $desiredValidat,
        string $actorId
    ): string {
        return hash('sha256', json_encode([
            'request_id' => $requestId,
            'uuid_operation' => $uuidOperation,
            'id_insc' => $idInsc,
            'desired_validat' => $desiredValidat,
            'actor_id' => $actorId,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function assertSame(array $row, string $fingerprint): void
    {
        if (!hash_equals((string) $row['REQUEST_FINGERPRINT'], $fingerprint)) {
            throw SifException::conflict('Secretary decision enrollment/request has conflicting actor or payload.');
        }
    }

    private function summary(array $row, bool $reused): array
    {
        return [
            'request_id' => (string) $row['REQUEST_ID'],
            'uuid_operation' => (string) $row['UUID_OPERATION'],
            'state' => (string) $row['STATE'],
            'idempotency_reused' => $reused,
            'review_reason' => $row['REVIEW_REASON'] ?? null,
        ];
    }

    private function load(\PDO $db, string $requestId): ?array
    {
        return $this->one(
            $db,
            'SELECT * FROM novice_secretary_decision_journal WHERE REQUEST_ID = ?',
            [$requestId]
        );
    }

    private function loadRequired(\PDO $db, string $requestId): array
    {
        return $this->load($db, $requestId)
            ?? throw new \RuntimeException('Durable secretary journal entry disappeared.');
    }

    private function one(\PDO $db, string $sql, array $parameters): ?array
    {
        $rows = $this->many($db, $sql, $parameters);
        if (count($rows) > 1) {
            throw SifException::conflict('Ambiguous secretary journal source.');
        }
        return $rows[0] ?? null;
    }

    private function many(\PDO $db, string $sql, array $parameters): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($parameters)) {
            throw SifException::unavailable('Secretary journal source read failed.');
        }
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function exec(\PDO $db, string $sql, array $parameters): void
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($parameters)) {
            throw SifException::unavailable('Secretary journal write failed.');
        }
        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict('Secretary journal phase did not update exactly one row.');
        }
    }

    private function assertCommittedLegacy(\PDO $db): void
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Secretary journal requires committed WEB observations.');
        }
    }

    private function transaction(\PDO $db, callable $callback): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Secretary decision journal owns its SIF transaction.');
        }
        if (!$db->beginTransaction()) {
            throw SifException::unavailable('Could not start secretary decision journal.');
        }
        try {
            $result = $callback();
            if (!$db->commit()) {
                throw SifException::unavailable('Secretary journal commit outcome requires review.');
            }
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
