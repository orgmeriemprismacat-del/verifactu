<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * One durable, fixed-recipient internal resguard for an independent manual F1.
 * This only stages an outbox row inside the SAME F1 transaction.
 * A pending F1 has UUID_PAYMENT=null and must never create a CHARGE.
 * SMTP is exclusively owned by the existing UC058 postcommit worker.
 */
final class ManualIndependentInvoiceNotice
{
    public const TEMPLATE = 'MANUAL_INDEPENDENT_F1_RESGUARD';
    public const VERSION = 'v1';
    public const LEGACY_OPTIONAL_VERSION = 'v2';
    public const LEGACY_DETAILED_OPTIONAL_VERSION = 'v3';
    public const OPTIONAL_VERSION = 'v4';
    public const OPTIONAL_TEMPLATE = 'MANUAL_INDEPENDENT_F1_OPTIONAL';
    private const PREFIX = 'MANUAL_INDEPENDENT_RESGUARD|';

    public static function message(array $issued, string $commandId, string $reason): array
    {
        $invoice = (string) ($issued['uuid_factura'] ?? '');
        $payment = $issued['uuid_payment'] ?? null;
        $uuid = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di';
        if (preg_match($uuid, $commandId) !== 1
            || preg_match($uuid, $invoice) !== 1
            || ($payment !== null && (!is_string($payment) || preg_match($uuid, $payment) !== 1))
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
                'payment_uuid' => $payment === null ? null : strtolower($payment),
                'reason_sha256' => hash('sha256', $reason),
            ],
            'uuid_factura' => strtolower($invoice),
            'uuid_payment' => $payment === null ? null : strtolower($payment),
            'correlation_id' => $key,
        ];
    }

    /** Caller derives the recipient from frozen SIF fiscal identity, not HTTP. */
    public static function optionalMessage(
        array $issued, string $commandId, string $reason,
        string $destination, string $email, string $version=self::OPTIONAL_VERSION
    ): array {
        if (!in_array($destination, ['CONTACT', 'GESTIO'], true)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strtolower(trim($email)) !== $email
            || strpbrk($email, "\r\n\0") !== false
            || ($destination === 'GESTIO' && $email !== 'gestio@prisma.cat')
            || ($destination === 'CONTACT' && $email === 'gestio@prisma.cat')) {
            throw new \InvalidArgumentException('Unverified manual invoice mail destination');
        }
        $notice = self::message($issued, $commandId, $reason);
        $key = 'MANUAL_INDEPENDENT_OPTIONAL|' . strtolower($commandId) . '|' . $destination;
        $notice['idempotency_key'] = $key;
        $notice['correlation_id'] = $key;
        $notice['template_code'] = self::OPTIONAL_TEMPLATE;
        if(!in_array($version,[self::VERSION,self::LEGACY_OPTIONAL_VERSION,self::LEGACY_DETAILED_OPTIONAL_VERSION,self::OPTIONAL_VERSION],true))throw new \InvalidArgumentException('Unknown optional notice version');
        $notice['template_version']=$version;
        $notice['recipient_type'] = $destination === 'CONTACT' ? 'FISCAL_CONTACT' : 'GESTIO';
        $notice['recipient_hash'] = hash('sha256', $email);
        $notice['payload']['destination'] = $destination;
        return $notice;
    }

    /**
     * An outbox row is not a delivery guarantee. Never claim a failed
     * or in-flight SMTP notification was newly queued on a replay.
     */
    public static function optionalDeliveryOutcome(string $status): string
    {
        return match ($status) {
            'PENDING' => 'QUEUED_OR_REUSED',
            'SENDING' => 'DELIVERY_UNCERTAIN',
            'SENT' => 'ACCEPTED_BY_SMTP',
            default => 'DELIVERY_REQUIRES_REVIEW',
        };
    }

    /**
     * The operator chooses CONTACT, GESTIO or nobody once per manual F1.
     * Reject a second optional recipient even if it uses a different
     * idempotency key. The caller holds the invoice FOR UPDATE lock.
     */
    public static function assertSingleOptionalDestination(
        array $rows, string $commandId, string $destination, string $invoiceUuid
    ): void {
        if (!in_array($destination, ['CONTACT', 'GESTIO'], true)
            || count($rows) > 1) {
            throw SifException::conflict('Manual invoice optional recipient is ambiguous');
        }
        $key = 'MANUAL_INDEPENDENT_OPTIONAL|' . strtolower($commandId) . '|' . $destination;
        $recipient = $destination === 'CONTACT' ? 'FISCAL_CONTACT' : 'GESTIO';
        foreach ($rows as $row) {
            if (!is_array($row)
                || ($row['IDEMPOTENCY_KEY'] ?? null) !== $key
                || ($row['UUID_FACTURA'] ?? null) !== strtolower($invoiceUuid)
                || ($row['TEMPLATE_CODE'] ?? null) !== self::OPTIONAL_TEMPLATE
                || ($row['RECIPIENT_TYPE'] ?? null) !== $recipient) {
                throw SifException::conflict('Manual invoice already has another optional recipient');
            }
        }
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
