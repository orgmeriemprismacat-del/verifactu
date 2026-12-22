<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Dedicated UC-002 notice consumer. Never creates money or fiscal documents.
 * No automatic batch or resend after SMTP ambiguity; dry-run is the default.
 */
final class ManualCourseReceiptDeliveryWorker
{
    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private ManualCourseReceiptMailComposer $composer,
        private ?NotificationMailTransportInterface $transport = null
    ) {
    }

    public function processOne(PDO $sif, PDO $web, string $uuidNotification, bool $send = false): array
    {
        if (!is_string($uuidNotification)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $uuidNotification) !== 1) {
            throw SifException::validation('Invalid manual receipt notification UUID');
        }
        $uuidNotification = strtolower($uuidNotification);
        if ($send && (!in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['development', 'preproduction'], true)
            || getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1'
            || getenv('SIF_UC002_MANUAL_RECEIPT_SMTP_ENABLED') !== '1'
            || $this->transport === null)) {
            throw SifException::forbidden('Manual receipt SMTP is not explicitly authorized in DEV');
        }

        $row = $this->load($sif, $uuidNotification);
        if ($row === null) {
            return ['uuid_notification' => $uuidNotification, 'status' => 'NOT_FOUND', 'sent' => false];
        }
        $template = $row['TEMPLATE_CODE'] ?? null;
        if (!in_array($template, ['MANUAL_COURSE_RECEIPT', 'MANUAL_INSTALLMENT_RECEIPT'], true)) {
            return ['uuid_notification' => $uuidNotification, 'status' => 'NOT_MANUAL_RECEIPT', 'sent' => false];
        }
        if ($send && $template === 'MANUAL_INSTALLMENT_RECEIPT'
            && (getenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED') !== '1'
                || getenv('SIF_UC023_MANUAL_INSTALLMENT_SMTP_ENABLED') !== '1')) {
            throw SifException::forbidden('UC-023 installment SMTP is not separately authorized');
        }

        $status = (string) ($row['STATUS'] ?? '');
        if (in_array($status, ['SENT', 'SENDING', 'FAILED', 'CANCELLED'], true)) {
            return [
                'uuid_notification' => $uuidNotification,
                'status' => $status,
                'sent' => false,
                'reason' => $status === 'SENDING' ? 'AMBIGUOUS_REQUIRES_REVIEW' : 'TERMINAL_NO_RESEND',
            ];
        }
        if ($status !== 'PENDING') {
            throw SifException::conflict('Manual notice is not in a known deliverable state');
        }

        $due = (string) ($row['NEXT_ATTEMPT_AT'] ?? '');
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u');
        if ($due !== '' && $due > $now) {
            return ['uuid_notification' => $uuidNotification, 'status' => 'NOT_DUE', 'sent' => false];
        }

        // Preclaim preparation never reserves a delivery attempt or sends SMTP.
        try {
            $prepared = $this->composer->prepare($sif, $web, $row);
        } catch (\Throwable) {
            return ['uuid_notification' => $uuidNotification, 'status' => 'REVIEW_REQUIRED', 'sent' => false];
        }

        if (!$send) {
            return ['uuid_notification' => $uuidNotification, 'status' => 'SIMULATED_READY', 'sent' => false];
        }

        $claim = $this->delivery->claim($sif, $uuidNotification, 'SMTP');
        if (($claim['should_send'] ?? false) !== true) {
            return [
                'uuid_notification' => $uuidNotification,
                'status' => (string) ($claim['status'] ?? 'NOT_CLAIMED'),
                'reason' => (string) ($claim['reason'] ?? 'NOT_CLAIMED'),
                'sent' => false,
            ];
        }
        $attempt = (string) $claim['uuid_delivery_attempt'];

        try {
            // Detect changes between prepare and the exclusive delivery claim.
            $afterClaim = $this->load($sif, $uuidNotification);
            // A missing/terminal row may already have been reconciled by a
            // different operator. Preserve that actor's state: never try to
            // mark it FAILED and never dispatch SMTP from a stale claim.
            if (!is_array($afterClaim) || !self::stillClaimedForDispatch($afterClaim)) {
                return [
                    'uuid_notification' => $uuidNotification,
                    'status' => 'REVIEW_REQUIRED',
                    'reason' => 'POSTCLAIM_STATUS_CHANGED',
                    'sent' => false,
                ];
            }
            // These identity columns must be byte-identical. PAYLOAD_JSON
            // is deliberately not compared as raw text: a JSON object's
            // member order is irrelevant. Composer::prepare re-reads the
            // original SIF/WEB receipt and strictly checks every payload
            // field/type/value below before any transport call.
            foreach ([
                'IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION',
                'RECIPIENT_TYPE', 'RECIPIENT_HASH',
                'UUID_FACTURA', 'UUID_PAYMENT', 'CORRELATION_ID',
            ] as $field) {
                if (($afterClaim[$field] ?? null) !== ($row[$field] ?? null)) {
                    throw new \RuntimeException('Manual receipt notification changed after claim');
                }
            }
            $current = $this->composer->prepare($sif, $web, $afterClaim);
            if ($current !== $prepared) {
                throw new \RuntimeException('Manual receipt recipient/content changed before SMTP');
            }
        } catch (\Throwable) {
            // Definitively before transport: do not leave an ambiguous SENDING.
            $this->delivery->complete($sif, $uuidNotification, $attempt, false, null, 'PRE_SEND_CONFLICT');
            return ['uuid_notification' => $uuidNotification, 'status' => 'FAILED_PRE_SEND', 'sent' => false];
        }

        try {
            $providerRef = $this->transport->send(
                $prepared,
                (string) $row['IDEMPOTENCY_KEY']
            );
            if (trim($providerRef)==='' || strlen($providerRef)>120 || preg_match('/[[:cntrl:]]/',$providerRef)) {
                return ['uuid_notification'=>$uuidNotification,'status'=>'AMBIGUOUS_REVIEW','sent'=>false];
            }
        } catch (\Throwable) {
            // The provider may have accepted before the timeout. Never resend.
            return ['uuid_notification' => $uuidNotification, 'status' => 'AMBIGUOUS_REVIEW', 'sent' => false];
        }

        try {
            $result = $this->delivery->complete(
                $sif, $uuidNotification, $attempt, true, $providerRef
            );
            return [
                'uuid_notification' => $uuidNotification,
                'status' => (string) ($result['status'] ?? 'SENT'),
                'sent' => true,
            ];
        } catch (\Throwable) {
            // SMTP acceptance cannot be rolled back; do not send a second email.
            return ['uuid_notification' => $uuidNotification, 'status' => 'ACCEPTED_UNRECORDED_REVIEW', 'sent' => true];
        }
    }

    /**
     * A committed claim is deliverable only while the original row remains
     * SENDING. Other states belong to inspection/reconciliation, not SMTP.
     */
    private static function stillClaimedForDispatch(array $row): bool
    {
        return ($row['STATUS'] ?? null) === 'SENDING';
    }

    private function load(PDO $db, string $uuid): ?array
    {
        $stmt = $db->prepare(
            'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, TEMPLATE_VERSION,
                    RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON, UUID_FACTURA,
                    UUID_PAYMENT, CORRELATION_ID, STATUS, NEXT_ATTEMPT_AT
             FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
        );
        $stmt->execute([$uuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}

