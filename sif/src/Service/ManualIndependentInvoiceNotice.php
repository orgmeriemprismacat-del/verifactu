<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * One durable, fixed-recipient internal resguard for an independent manual F1.
 * This only stages an outbox row inside the SAME invoice+CHARGE transaction.
 * SMTP is exclusively owned by the existing UC058 postcommit worker.
 */
final class ManualIndependentInvoiceNotice
{
    public const TEMPLATE = 'MANUAL_INDEPENDENT_F1_RESGUARD';
    public const VERSION = 'v1';
    private const PREFIX = 'MANUAL_INDEPENDENT_RESGUARD|';

    public static function message(array $issued, string $commandId, string $reason): array
    {
        $invoice = (string) ($issued['uuid_factura'] ?? '');
        $payment = (string) ($issued['uuid_payment'] ?? '');
        $uuid = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di';
        if (preg_match($uuid, $commandId) !== 1
            || preg_match($uuid, $invoice) !== 1
            || preg_match($uuid, $payment) !== 1
            || $reason === '' || strlen($reason) > 80
            || trim($reason) !== $reason
            || preg_match('//u', $reason) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/', $reason) === 1) {
            throw new \InvalidArgumentException('Invalid manual resguard invoice identity');
        }
        $key = self::PREFIX . strtolower($commandId);
        return [
            'idempotency_key' => $key,
            'template_code' => self::TEMPLATE,
            'template_version' => self::VERSION,
            'recipient_type' => 'GESTIO_RESGUARD',
            'recipient_hash' => hash('sha256', PaymentResguardCopyPolicy::RECIPIENT),
            'payload' => [
                'command_id' => strtolower($commandId),
                'invoice_uuid' => strtolower($invoice),
                'payment_uuid' => strtolower($payment),
                'reason_sha256' => hash('sha256', $reason),
            ],
            'uuid_factura' => strtolower($invoice),
            'uuid_payment' => strtolower($payment),
            'correlation_id' => $key,
        ];
    }

    public static function enqueue(PDO $db, array $issued, string $commandId, string $reason): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Manual invoice resguard must join fiscal COMMIT');
        }
        return (new NotificationOutboxRepository(new UuidGenerator()))->enqueue(
            $db, self::message($issued, $commandId, $reason)
        );
    }
}
