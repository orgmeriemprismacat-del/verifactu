<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Manual evidence-only recovery for an SMTP handoff that was proven accepted
 * by the provider while the process died before persisting SENT.
 *
 * NEVER sends a message. The operator must supply a positive external SMTP
 * acceptance reference. All changes are atomic; unknown outcomes stay SENDING.
 */
final class NotificationManualAcceptanceReconciliationService
{
    public function markAccepted(
        \PDO $db,
        string $uuidNotification,
        string $uuidAttempt,
        string $operator,
        string $providerRef,
        string $evidenceRef
    ): array {
        if (preg_match('/^[a-f0-9-]{36}$/iD', $uuidNotification) !== 1
            || preg_match('/^[a-f0-9-]{36}$/iD', $uuidAttempt) !== 1
            || preg_match('/^[A-Za-z0-9._@-]{3,80}$/D', $operator) !== 1
            || preg_match('/^[A-Za-z0-9._@<>-]{6,120}$/D', $providerRef) !== 1
            || preg_match('/^[A-Za-z0-9._:-]{6,120}$/D', $evidenceRef) !== 1
        ) {
            throw new \InvalidArgumentException('Incomplete SMTP acceptance reconciliation evidence');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('SMTP reconciliation owns its transaction');
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                'SELECT STATUS FROM notification_outbox WHERE UUID_NOTIFICATION = ? FOR UPDATE'
            );
            $stmt->execute([$uuidNotification]);
            $outboxStatus = $stmt->fetchColumn();
            if ($outboxStatus !== 'SENDING') {
                throw new \RuntimeException('SMTP reconciliation requires ambiguous SENDING notice');
            }

            $stmt = $db->prepare(
                'SELECT STATUS, CHANNEL, STARTED_AT,
                        (STARTED_AT <= DATE_SUB(CURRENT_TIMESTAMP(6), INTERVAL 120 SECOND))
                           AS STALE_FOR_REVIEW
                 FROM notification_delivery_attempt
                 WHERE UUID_DELIVERY_ATTEMPT = ? AND UUID_NOTIFICATION = ? FOR UPDATE'
            );
            $stmt->execute([$uuidAttempt, $uuidNotification]);
            $attempt = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($attempt)
                || $attempt['STATUS'] !== 'SENDING'
                || $attempt['CHANNEL'] !== 'SMTP'
            ) {
                throw new \RuntimeException('No matching active SMTP handoff');
            }

            // Do not allow marking in-flight sends as confirmed; the explicit
            // manual check is a recovery path, not a racing second worker.
            if ((int) $attempt['STALE_FOR_REVIEW'] !== 1) {
                throw new \RuntimeException('SMTP handoff is too recent for recovery');
            }

            $detail = 'MANUAL_SMTP_ACCEPTANCE|operator=' . $operator
                . '|evidence=' . $evidenceRef;
            $stmt = $db->prepare(
                "UPDATE notification_delivery_attempt
                 SET STATUS = 'SENT', PROVIDER_REF = ?, ERROR_CODE = NULL,
                     ERROR_DETAIL = ?, FINISHED_AT = CURRENT_TIMESTAMP(6)
                 WHERE UUID_DELIVERY_ATTEMPT = ? AND UUID_NOTIFICATION = ?
                   AND STATUS = 'SENDING'"
            );
            $stmt->execute([$providerRef, $detail, $uuidAttempt, $uuidNotification]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('SMTP handoff reconciliation lost active attempt');
            }

            $stmt = $db->prepare(
                "UPDATE notification_outbox
                 SET STATUS = 'SENT', SENT_AT = CURRENT_TIMESTAMP(6),
                     NEXT_ATTEMPT_AT = NULL
                 WHERE UUID_NOTIFICATION = ? AND STATUS = 'SENDING'"
            );
            $stmt->execute([$uuidNotification]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('SMTP reconciliation lost outbox state');
            }

            $db->commit();
            return [
                'uuid_notification' => $uuidNotification,
                'status' => 'SENT',
                'reconciled_from_provider_evidence' => true,
                'sent_another_email' => false,
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
