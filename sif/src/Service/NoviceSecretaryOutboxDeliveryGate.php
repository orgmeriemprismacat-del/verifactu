<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-111 A111-03: fail closed before an SMTP worker claims a secretary decision.
 *
 * The journal row is locked FIRST, and the outbox row is subsequently locked
 * by NotificationOutboxDeliveryService, matching the journal->outbox order of
 * confirmOutbox(). No delivery is attempted, no email is resolved/sent here.
 *
 * This is a SIF-only guard. It cannot make a legacy/SIF transaction atomic,
 * protect against unauthorized direct DB writes or replace SMTP uncertainty
 * reconciliation. Requires the DRAFT novice_secretary_decision_journal schema.
 */
final class NoviceSecretaryOutboxDeliveryGate
{
    public function applies(array $candidate): bool
    {
        return str_starts_with((string) ($candidate['IDEMPOTENCY_KEY'] ?? ''), 'NOTIFY|UC111|DECISION|')
            || str_starts_with((string) ($candidate['TEMPLATE_CODE'] ?? ''), 'NOVICE_DECISION_')
            || str_starts_with((string) ($candidate['CORRELATION_ID'] ?? ''), 'NOVICE|DECISION|');
    }

    /**
     * Detect a journal-owned notice even if a corrupted producer stripped
     * ALL three UC-111 markers (idempotency key, template and correlation).
     * Invoked only for notices not otherwise identified as UC-111.
     *
     * A missing journal TABLE permits ordinary pre-migration notifications:
     * no persisted UC-111 recipient UUID can exist in that schema. All other
     * query errors fail closed. The owning journal row is never changed.
     */
    public function hasJournalBinding(\PDO $db, string $uuidNotification): bool
    {
        try {
            $stmt = $db->prepare(
                'SELECT UUID_JOURNAL
                 FROM novice_secretary_decision_journal
                 WHERE STUDENT_UUID_NOTIFICATION = ?
                    OR SECRETARY_UUID_NOTIFICATION = ?
                 LIMIT 1'
            );
            if (!$stmt instanceof \PDOStatement
                || !$stmt->execute([$uuidNotification, $uuidNotification])) {
                // In PDO::ERRMODE_SILENT an unsuccessful journal lookup
                // must not turn a journal-bound notice into a generic one.
                throw SifException::unavailable(
                    'UC-111 journal membership query failed; refuse notification claim.'
                );
            }
            $binding = $stmt->fetchColumn();
            if ($binding === false
                && !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable(
                    'UC-111 journal membership fetch failed; refuse notification claim.'
                );
            }
            return $binding !== false;
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '42S02'
                && (int) ($exception->errorInfo[1] ?? 0) === 1146
            ) {
                return false;
            }
            throw SifException::unavailable(
                'UC-111 journal membership cannot be checked before notification delivery.'
            );
        }
    }

    /**
     * Must be invoked INSIDE the same SIF transaction, BEFORE the outbox row
     * is SELECTed FOR UPDATE. Caller must verify candidate==locked outbox row.
     */
    public function lockReady(\PDO $db, array $candidate): void
    {
        if (!$this->applies($candidate)) {
            return;
        }

        $key = (string) ($candidate['IDEMPOTENCY_KEY'] ?? '');
        if (!preg_match(
            '/^NOTIFY\|UC111\|DECISION\|([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})\|(ALUMNE|SECRETARIA)$/D',
            $key,
            $matches
        )) {
            throw SifException::conflict('Invalid UC-111 decision notification idempotency key.');
        }

        [$whole, $uuidOperation, $recipient] = $matches;
        try {
            $stmt = $db->prepare(
                'SELECT UUID_OPERATION, ID_INSC, DESIRED_VALIDAT, STATE,
                        STUDENT_UUID_NOTIFICATION, SECRETARY_UUID_NOTIFICATION,
                        STUDENT_RECIPIENT_HASH, SECRETARY_RECIPIENT_HASH
                 FROM novice_secretary_decision_journal
                 WHERE UUID_OPERATION = ? FOR UPDATE'
            );
            $stmt->execute([$uuidOperation]);
            $journal = $stmt->fetch(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('UC-111 journal gate is unavailable; refuse notification delivery.');
        }

        $uuid = (string) ($candidate['UUID_NOTIFICATION'] ?? '');
        $hash = strtolower((string) ($candidate['RECIPIENT_HASH'] ?? ''));
        $expected = (int) ($journal['DESIRED_VALIDAT'] ?? 0);
        $decision = $expected === 1 ? 'VALIDATED' : ($expected === 2 ? 'REJECTED' : '');
        $uuidField = $recipient === 'ALUMNE' ? 'STUDENT_UUID_NOTIFICATION' : 'SECRETARY_UUID_NOTIFICATION';
        $hashField = $recipient === 'ALUMNE' ? 'STUDENT_RECIPIENT_HASH' : 'SECRETARY_RECIPIENT_HASH';
        $expectedHash = strtolower((string) ($journal[$hashField] ?? ''));
        $payload = json_decode((string) ($candidate['PAYLOAD_JSON'] ?? ''), true);
        $course = NoviceSecretaryOperationPolicy::course(is_array($payload) ? ($payload['course_code'] ?? null) : null);
        $expectedPayload = [
            'source_type' => 'CURS',
            'course_code' => $course,
            'inscription_id' => (int) ($journal['ID_INSC'] ?? 0),
            'decision' => $decision,
            'recipient_resolution' => NoviceSecretaryOperationPolicy::recipientResolution($course, $recipient),
            'contains_secret_or_code' => false,
        ];

        // MySQL JSON columns may reorder object keys; compare canonical maps.
        if (is_array($payload)) {
            ksort($payload, SORT_STRING);
        }
        ksort($expectedPayload, SORT_STRING);

        if (!is_array($journal)
            || (string) $journal['STATE'] !== 'OUTBOX_QUEUED'
            || $decision === ''
            || $uuid === ''
            || !hash_equals((string) ($journal[$uuidField] ?? ''), $uuid)
            || !preg_match('/^[a-f0-9]{64}$/D', $expectedHash)
            || !hash_equals($expectedHash, $hash)
            || (string) ($candidate['RECIPIENT_TYPE'] ?? '') !== $recipient
            || (string) ($candidate['TEMPLATE_CODE'] ?? '')
                !== 'NOVICE_DECISION_' . $decision . '_' . $recipient
            || (string) ($candidate['TEMPLATE_VERSION'] ?? '') !== 'v1'
            || (string) ($candidate['CORRELATION_ID'] ?? '')
                !== 'NOVICE|DECISION|' . $uuidOperation
            || !is_array($payload)
            || $payload !== $expectedPayload
        ) {
            throw SifException::conflict('UC-111 notification is not authorized by a matching completed journal.');
        }

        // The journal is an immutable checkpoint, not authority to send after
        // the SIF decision or canonical participant has drifted. Lock these
        // SIF rows after the journal but before the outbox claim.
        $projected = $db->prepare(
            "SELECT op.SOURCE_TYPE, op.SOURCE_ID, op.PRODUCT_TYPE, op.PRODUCT_CODE,
                    op.STATUS AS OPERATION_STATUS, op.OPERATION_TYPE, op.CLASSIFICATION,
                    op.PRICE_SNAPSHOT_JSON, op.UUID_INTENT, op.UUID_PAYMENT, op.UUID_FACTURA,
                    dv.STATUS AS DECISION_STATUS,
                    dv.SUBJECT_PARTY_KEY, cp.PARTY_KEY, cp.NIF_CIF
             FROM commercial_operation op
             JOIN discount_validation dv ON dv.UUID_OPERATION = op.UUID_OPERATION
                 AND dv.DISCOUNT_TYPE = 'NOVICE_TEACHER'
             JOIN commercial_operation_party cp ON cp.UUID_OPERATION = op.UUID_OPERATION
                 AND cp.PARTY_ROLE = 'PARTICIPANT'
             WHERE op.UUID_OPERATION = ? FOR UPDATE"
        );
        $projected->execute([$uuidOperation]);
        $rows = $projected->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1
            || (string) $rows[0]['SOURCE_TYPE'] !== 'CURS'
            || (string) $rows[0]['SOURCE_ID'] !== (string) $journal['ID_INSC']
            || (string) $rows[0]['PRODUCT_TYPE'] !== 'CURS'
            || (string) $rows[0]['PRODUCT_CODE'] !== $course
            || (string) $rows[0]['DECISION_STATUS'] !== $decision
            || trim((string) $rows[0]['PARTY_KEY']) === ''
            || trim((string) $rows[0]['NIF_CIF']) === ''
            || (string) $rows[0]['SUBJECT_PARTY_KEY'] !== (string) $rows[0]['PARTY_KEY']
        ) {
            throw SifException::conflict('UC-111 SIF decision or participant drifted after journal checkpoint.');
        }
        NoviceSecretaryOperationPolicy::assertProjected($rows[0]);
    }
}
