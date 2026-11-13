<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Final UC-111 recipient binding before handing the email to an SMTP adapter.
 *
 * Does NOT send messages, create attempts or fetch plaintext emails. The
 * caller must resolve the address from a trusted server-side source and pass
 * the EXACT normalized value returned here to the transport. Calling this
 * guard does not create cross-database or SMTP exactly-once guarantees.
 */
final class NoviceSecretarySmtpRecipientGuard
{
    public function authorize(
        \PDO $sifDb,
        string $uuidNotification,
        string $uuidDeliveryAttempt,
        string $resolvedEmail
    ): string {
        $uuidNotification = strtolower(trim($uuidNotification));
        $uuidDeliveryAttempt = strtolower(trim($uuidDeliveryAttempt));
        $email = strtolower(trim($resolvedEmail));
        if (!$this->isUuid($uuidNotification)
            || !$this->isUuid($uuidDeliveryAttempt)
            || $email === ''
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw SifException::validation('Invalid UC-111 SMTP delivery recipient context.');
        }

        try {
            $stmt = $sifDb->prepare(
                'SELECT n.UUID_NOTIFICATION, n.STATUS AS NOTIFICATION_STATUS,
                        n.RECIPIENT_TYPE, n.RECIPIENT_HASH,
                        n.IDEMPOTENCY_KEY, n.TEMPLATE_CODE, n.TEMPLATE_VERSION,
                        n.CORRELATION_ID, n.PAYLOAD_JSON, a.STATUS AS ATTEMPT_STATUS,
                        j.UUID_OPERATION, j.ID_INSC, j.DESIRED_VALIDAT, j.STATE AS JOURNAL_STATE,
                        j.STUDENT_UUID_NOTIFICATION, j.SECRETARY_UUID_NOTIFICATION,
                        j.STUDENT_RECIPIENT_HASH, j.SECRETARY_RECIPIENT_HASH,
                        op.SOURCE_TYPE, op.SOURCE_ID, op.PRODUCT_TYPE, op.PRODUCT_CODE,
                        op.STATUS AS OPERATION_STATUS, op.OPERATION_TYPE, op.CLASSIFICATION,
                        op.PRICE_SNAPSHOT_JSON, op.UUID_INTENT, op.UUID_PAYMENT, op.UUID_FACTURA,
                        dv.STATUS AS DECISION_STATUS,
                        dv.SUBJECT_PARTY_KEY, cp.PARTY_KEY, cp.NIF_CIF
                 FROM notification_outbox n
                 JOIN notification_delivery_attempt a
                   ON a.UUID_NOTIFICATION = n.UUID_NOTIFICATION
                   AND a.UUID_DELIVERY_ATTEMPT = ?
                 JOIN novice_secretary_decision_journal j
                   ON j.STUDENT_UUID_NOTIFICATION = n.UUID_NOTIFICATION
                   OR j.SECRETARY_UUID_NOTIFICATION = n.UUID_NOTIFICATION
                 JOIN commercial_operation op
                   ON op.UUID_OPERATION = j.UUID_OPERATION
                 JOIN discount_validation dv
                   ON dv.UUID_OPERATION = j.UUID_OPERATION
                   AND dv.DISCOUNT_TYPE = \'NOVICE_TEACHER\'
                 JOIN commercial_operation_party cp
                   ON cp.UUID_OPERATION = j.UUID_OPERATION
                   AND cp.PARTY_ROLE = \'PARTICIPANT\'
                 WHERE n.UUID_NOTIFICATION = ?
                 LIMIT 2'
            );
            $stmt->execute([$uuidDeliveryAttempt, $uuidNotification]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('UC-111 SMTP recipient evidence is unavailable.');
        }

        if (count($rows) !== 1) {
            throw SifException::conflict('UC-111 SMTP claim and journal must be unique and present.');
        }

        $row = $rows[0];
        $role = (string) $row['RECIPIENT_TYPE'];
        $operation = strtolower((string) $row['UUID_OPERATION']);
        $decision = (int) $row['DESIRED_VALIDAT'] === 1
            ? 'VALIDATED'
            : ((int) $row['DESIRED_VALIDAT'] === 2 ? 'REJECTED' : '');
        $uuidField = $role === 'ALUMNE'
            ? 'STUDENT_UUID_NOTIFICATION'
            : 'SECRETARY_UUID_NOTIFICATION';
        $hashField = $role === 'ALUMNE'
            ? 'STUDENT_RECIPIENT_HASH'
            : 'SECRETARY_RECIPIENT_HASH';
        $journalHash = strtolower((string) ($row[$hashField] ?? ''));
        $outboxHash = strtolower((string) ($row['RECIPIENT_HASH'] ?? ''));
        $actualHash = hash('sha256', $email);
        // Recheck the *entire* authorized message after claim and before
        // handing it to the transport. Otherwise a payload modified after the
        // claim could bypass the preclaim gate while the To-hash still matches.
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        $course = NoviceSecretaryOperationPolicy::course($row['PRODUCT_CODE'] ?? null);
        $expectedPayload = [
            'source_type' => 'CURS',
            'course_code' => $course,
            'inscription_id' => (int) ($row['ID_INSC'] ?? 0),
            'decision' => $decision,
            'recipient_resolution' => NoviceSecretaryOperationPolicy::recipientResolution($course, $role),
            'contains_secret_or_code' => false,
        ];
        if (is_array($payload)) {
            ksort($payload, SORT_STRING);
        }
        ksort($expectedPayload, SORT_STRING);

        if (!in_array($role, ['ALUMNE', 'SECRETARIA'], true)
            || $decision === ''
            || !$this->isUuid($operation)
            || (string) $row['JOURNAL_STATE'] !== 'OUTBOX_QUEUED'
            || (string) $row['NOTIFICATION_STATUS'] !== 'SENDING'
            || (string) $row['ATTEMPT_STATUS'] !== 'SENDING'
            || (string) ($row[$uuidField] ?? '') !== $uuidNotification
            || !preg_match('/^[a-f0-9]{64}$/D', $journalHash)
            || !hash_equals($journalHash, $outboxHash)
            || !hash_equals($journalHash, $actualHash)
            || (string) $row['IDEMPOTENCY_KEY']
                !== 'NOTIFY|UC111|DECISION|' . $operation . '|' . $role
            || (string) $row['CORRELATION_ID'] !== 'NOVICE|DECISION|' . $operation
            || (string) $row['TEMPLATE_CODE'] !== 'NOVICE_DECISION_' . $decision . '_' . $role
            || (string) $row['TEMPLATE_VERSION'] !== 'v1'
            || !is_array($payload)
            || $payload !== $expectedPayload
            || (string) $row['SOURCE_TYPE'] !== 'CURS'
            || (string) $row['SOURCE_ID'] !== (string) $row['ID_INSC']
            || (string) $row['PRODUCT_TYPE'] !== 'CURS'
            || (string) $row['DECISION_STATUS'] !== $decision
            || trim((string) $row['PARTY_KEY']) === ''
            || trim((string) $row['NIF_CIF']) === ''
            || (string) $row['SUBJECT_PARTY_KEY'] !== (string) $row['PARTY_KEY']
        ) {
            throw SifException::conflict('UC-111 resolved SMTP To address is not bound to the claimed journal intent.');
        }
        NoviceSecretaryOperationPolicy::assertProjected($row);

        // Return EXACTLY the value that the mail transport must use.
        return $email;
    }

    private function isUuid(string $uuid): bool
    {
        return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) === 1;
    }
}
