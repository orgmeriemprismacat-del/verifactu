<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * All fiscal/payment mutations have ALREADY committed when this worker runs.
 * Never calls InvoiceService, PaymentService or Redsys. SMTP cannot roll back
 * or repeat the original CHARGE.
 *
 * A transport exception is AMBIGUOUS (possibly accepted before timeout).
 * Never automatically requeue SENDING, including after process death.
 * PACK/GRUP receipts, GIFT purchases and committed USOC course changes. COURSE receipts remain separately owned.
 */
final class PrivatePaymentNotificationWorker
{
    // Never compete with the existing COURSE worker or WEB gift mailers.
    private const APPROVED_CODES = [
        'PACK_PAYMENT_CONFIRMED',
        'PACK_RECEIPT_CONFIRMED',
        'GROUP_RECEIPT_CONFIRMED',
        'RECIPIENT_SCOPED_RECEIPT_CONFIRMED',
        'GIFT_PAYMENT_CONFIRMED',
        'COURSE_CHANGE_CONFIRMED',
        // DEV only. This template is never delivered to original fiscal contacts.
        'UC049_DEV_INVOICE_QA',
    ];

    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private NotificationMailComposer $composer,
        private ?NotificationMailTransportInterface $transport = null
    ) {
    }

    public function runBatch(
        \PDO $sif,
        \PDO $legacy,
        string $documentRoot,
        int $limit = 25,
        bool $sendReal = false
    ): array {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Notification batch limit must be 1..100');
        }
        $eligible = self::APPROVED_CODES;
        if (getenv('SIF_ENV') !== 'development') {
            $eligible = array_values(array_diff($eligible, ['UC049_DEV_INVOICE_QA']));
        }
        $codes = implode(', ', array_map(
            static fn(string $code): string => "'" . $code . "'",
            $eligible
        ));
        // NotificationOutboxDeliveryService claims using Europe/Madrid.
        // Compare and postpone in the SAME clock domain; MySQL may run UTC.
        $nowMadrid = $this->nowMadrid();
        $query = $sif->prepare(
            "SELECT UUID_NOTIFICATION FROM notification_outbox
             WHERE STATUS = 'PENDING'
               AND TEMPLATE_CODE IN (" . $codes . ")
               AND (TEMPLATE_CODE <> 'COURSE_CHANGE_CONFIRMED' OR JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON,'$.usoc')) = 'true')
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= ?)
             ORDER BY ID ASC LIMIT " . $limit
        );
        $query->execute([$nowMadrid]);
        $results = [];
        foreach ($query->fetchAll(\PDO::FETCH_COLUMN) as $uuid) {
            $results[] = $this->processOne(
                $sif, $legacy, (string) $uuid, $documentRoot, $sendReal
            );
        }
        return $results;
    }

    public function processOne(
        \PDO $sif,
        \PDO $legacy,
        string $uuid,
        string $documentRoot,
        bool $sendReal = false
    ): array {
        if (!preg_match('/^[0-9a-f-]{36}$/iD', $uuid)) {
            throw new \InvalidArgumentException('Invalid notification UUID');
        }
        $statement = $sif->prepare(
            'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
        );
        $statement->execute([$uuid]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['uuid_notification' => $uuid, 'status' => 'NOT_FOUND'];
        }
        if ((string) $row['STATUS'] !== 'PENDING') {
            return ['uuid_notification' => $uuid, 'status' => (string) $row['STATUS'], 'sent' => false];
        }
        if ((string) $row['TEMPLATE_CODE'] === 'UC049_DEV_INVOICE_QA'
            && getenv('SIF_ENV') !== 'development') {
            return ['uuid_notification' => $uuid, 'status' => 'QA_ENV_DENIED', 'sent' => false];
        }
        if (!in_array((string) $row['TEMPLATE_CODE'], self::APPROVED_CODES, true)) {
            return ['uuid_notification' => $uuid, 'status' => 'UNSUPPORTED_TEMPLATE_REVIEW', 'sent' => false];
        }
        if ($row['TEMPLATE_CODE']==='COURSE_CHANGE_CONFIRMED' && (json_decode((string)$row['PAYLOAD_JSON'],true)['usoc'] ?? null)!==true) {
            return ['uuid_notification'=>$uuid,'status'=>'UNSUPPORTED_TEMPLATE_REVIEW','sent'=>false];
        }
        $next = (string) ($row['NEXT_ATTEMPT_AT'] ?? '');
        if ($next !== '' && $next > $this->nowMadrid()) {
            return ['uuid_notification' => $uuid, 'status' => 'NOT_DUE', 'sent' => false];
        }

        try {
            $prepared = $this->composer->prepare($sif, $legacy, $row, $documentRoot);
        } catch (\Throwable $error) {
            // Known PRE-SMTP preparation failure is safe to classify as FAILED;
            // an operator can repair the source and explicitly requeue it.
            if ($sendReal) {
                $claim = $this->delivery->claim($sif, $uuid);
                if ($claim['should_send'] === true) {
                    $this->delivery->complete(
                        $sif, $uuid, (string) $claim['uuid_delivery_attempt'],
                        false, null, 'PRE_SEND_CONFLICT'
                    );
                    return ['uuid_notification' => $uuid, 'status' => 'FAILED_PRE_SEND', 'sent' => false];
                }
            }
            return ['uuid_notification' => $uuid, 'status' => 'REVIEW_REQUIRED', 'sent' => false];
        }
        if ($prepared['ready'] !== true) {
            if ($sendReal && ($prepared['reason'] ?? '') === 'WAIT_DOCUMENT') {
                $postpone = $sif->prepare(
                    "UPDATE notification_outbox
                     SET NEXT_ATTEMPT_AT = ?
                     WHERE UUID_NOTIFICATION = ? AND STATUS = 'PENDING'"
                );
                $nextAttempt = (new \DateTimeImmutable(
                    'now', new \DateTimeZone('Europe/Madrid')
                ))->modify('+5 minutes')->format('Y-m-d H:i:s.u');
                $postpone->execute([$nextAttempt, $uuid]);
            }
            return ['uuid_notification' => $uuid, 'status' => (string) $prepared['reason'], 'sent' => false];
        }
        if (!$sendReal) {
            return ['uuid_notification' => $uuid, 'status' => 'SIMULATED_READY', 'sent' => false];
        }
        if ($this->transport === null) {
            throw new \LogicException('Real notification delivery has no configured transport');
        }

        // The SIF transaction commits BEFORE any network operation.
        $claim = $this->delivery->claim($sif, $uuid);
        if ($claim['should_send'] !== true) {
            return [
                'uuid_notification' => $uuid,
                'status' => (string) $claim['reason'],
                'sent' => false,
            ];
        }

        $attempt = (string) $claim['uuid_delivery_attempt'];
        // Pre-flight rendering was made on a read-only snapshot; a sender or
        // legacy email could have changed between preparation and claim.
        try {
            $refresh = $sif->prepare(
                'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?'
            );
            $refresh->execute([$uuid]);
            $current = $refresh->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($current)) {
                throw new \RuntimeException('Claimed notification disappeared');
            }
            foreach ([
                'IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION',
                'RECIPIENT_TYPE', 'RECIPIENT_HASH', 'PAYLOAD_JSON',
                'UUID_FACTURA', 'UUID_PAYMENT', 'CORRELATION_ID',
            ] as $field) {
                if ((string) ($row[$field] ?? '') !== (string) ($current[$field] ?? '')) {
                    throw new \RuntimeException('Claimed notification changed before SMTP');
                }
            }
            $latest = $this->composer->prepare($sif, $legacy, $current, $documentRoot);
            if ($latest['ready'] !== true
                || $latest['to'] !== $prepared['to']
                || $latest['subject'] !== $prepared['subject']
                || $latest['text'] !== $prepared['text']
                || hash('sha256', serialize($latest['attachments']))
                    !== hash('sha256', serialize($prepared['attachments']))
            ) {
                throw new \RuntimeException('Notification changed after claim');
            }
        } catch (\Throwable $error) {
            // Definitive PRE-TRANSPORT error: no SMTP send occurred. It may be
            // manually reviewed and requeued, but is never retried on autopilot.
            $this->delivery->complete($sif, $uuid, $attempt, false, null, 'PRE_SEND_CONFLICT');
            return ['uuid_notification' => $uuid, 'status' => 'FAILED_PRE_SEND', 'sent' => false];
        }

        try {
            $providerRef = $this->transport->send(
                $prepared,
                (string) $row['IDEMPOTENCY_KEY']
            );
        } catch (\Throwable $error) {
            // Timeout or a crash following SMTP 250 is unknowable locally.
            // Keep SENDING for operator investigation: NEVER second send.
            return ['uuid_notification' => $uuid, 'status' => 'AMBIGUOUS_REVIEW', 'sent' => false];
        }

        try {
            $completed = $this->delivery->complete($sif, $uuid, $attempt, true, $providerRef);
            return [
                'uuid_notification' => $uuid,
                'status' => (string) $completed['status'],
                'sent' => true,
            ];
        } catch (\Throwable $error) {
            // SMTP may have accepted and DB acknowledgement failed.
            return ['uuid_notification' => $uuid, 'status' => 'ACCEPTED_UNRECORDED_REVIEW', 'sent' => true];
        }
    }

    private function nowMadrid(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u');
    }

}
