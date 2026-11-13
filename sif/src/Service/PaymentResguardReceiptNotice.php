<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Separate, durable original PrisMa management copy for PACK/GRUP receipts.
 *
 * Independent from the customer's original outbox: one DS_ORDER may create
 * two SMTP deliveries, each with its own idempotency key and attempt journal.
 * This class never sends SMTP, changes payments or attaches fiscal documents.
 */
final class PaymentResguardReceiptNotice
{
    public const CODE = 'PAYMENT_RESGUARD_RECEIPT';
    public const EMAIL = 'resguard.gestio@formacio.prisma.cat';

    private const SOURCE_TYPES = [
        'PACK_PAYMENT_CONFIRMED' => 'ALUMNE',
        'PACK_RECEIPT_CONFIRMED' => 'ALUMNE',
        'GROUP_RECEIPT_CONFIRMED' => 'RESPONSABLE_GRUP',
        'RECIPIENT_SCOPED_RECEIPT_CONFIRMED' => 'FISCAL_RECIPIENT',
    ];

    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    /** Enqueue only within the same already-open SIF fiscal transaction. */
    public function enqueue(\PDO $sif, array $source, array $sourceResult): void
    {
        if (!$sif->inTransaction()) {
            throw new \LogicException('Resguard notification requires atomic SIF settlement transaction');
        }
        $message = self::message($source, $sourceResult);
        if (($sourceResult['idempotency_reused'] ?? null) === true) {
            // No automatic retroactive email from a pre-rollout payment.
            // An already-staged management copy is still checked for exact
            // idempotency on a legitimate replay.
            if ($this->outbox->findByIdempotencyKey($sif, $message['idempotency_key']) === null) {
                return;
            }
        }
        $this->outbox->enqueue($sif, $message);
    }

    /** @return array<string,mixed> */
    public static function message(array $source, array $sourceResult): array
    {
        $code = $source['template_code'] ?? null;
        $kind = is_string($code) ? (self::SOURCE_TYPES[$code] ?? null) : null;
        $payload = $source['payload'] ?? null;
        $uuidNotice = $sourceResult['uuid_notification'] ?? null;
        $order = is_array($payload) ? ($payload['ds_order'] ?? null) : null;
        $payment = $source['uuid_payment'] ?? null;
        if ($kind === null || !is_array($payload)
            || ($source['recipient_type'] ?? null) !== $kind
            || ($source['template_version'] ?? null) !== 'v1'
            || !is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuidNotice)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuidNotice) !== 1
            || !is_string($payment)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $payment) !== 1
            || ($source['idempotency_key'] ?? null) !== 'NOTIFY|' . $code . '|ORDER:' . $order
            || ($source['correlation_id'] ?? null) !== 'REDSYS|' . $order) {
            throw new \InvalidArgumentException('Management receipt lacks immutable original notification');
        }

        return [
            'idempotency_key' => 'NOTIFY|' . self::CODE . '|' . $code . '|ORDER:' . $order,
            'template_code' => self::CODE,
            'template_version' => 'v1',
            'recipient_type' => 'RESGUARD',
            'recipient_hash' => hash('sha256', self::EMAIL),
            'uuid_factura' => null,
            'uuid_payment' => $payment,
            'correlation_id' => 'REDSYS|' . $order,
            'payload' => [
                'source' => 'SIGNED_RECEIPT_OUTBOX',
                'source_notification_uuid' => $uuidNotice,
                'source_template_code' => $code,
                'source_payload_sha256' => self::payloadFingerprint($payload),
                'ds_order' => $order,
            ],
        ];
    }

    /** Stable across JSON-object key order, without weakening list ordering. */
    public static function payloadFingerprint(array $payload): string
    {
        self::sortObjectFields($payload);
        return hash('sha256', json_encode(
            $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        ));
    }

    private static function sortObjectFields(array &$data): void
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                self::sortObjectFields($value);
            }
        }
        unset($value);
        if (!array_is_list($data)) {
            ksort($data, SORT_STRING);
        }
    }
}
