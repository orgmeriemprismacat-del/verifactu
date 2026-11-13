<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Mandatory single-envelope archive for successfully confirmed Redsys payments.
 *
 * One SMTP handoff sends the original payment notice to its authorized
 * recipient and a hidden internal copy to PrisMa's management archive.
 * No second outbox row, worker, cron, invoice or payment is created.
 *
 * DEV is intentionally redirected to one QA inbox; PHPMailer cannot deliver
 * two separate copies to that same address just by adding a duplicate BCC.
 */
final class PaymentResguardCopyPolicy
{
    public const EMAIL = 'resguard.gestio@formacio.prisma.cat';

    private const PAYMENT_TEMPLATES = [
        'COURSE_PAYMENT_CONFIRMED',
        'PACK_PAYMENT_CONFIRMED',
        'PACK_RECEIPT_CONFIRMED',
        'GROUP_RECEIPT_CONFIRMED',
        'RECIPIENT_SCOPED_RECEIPT_CONFIRMED',
        'GIFT_PAYMENT_CONFIRMED',
    ];

    public static function requiresCopy(string $templateCode): bool
    {
        return in_array($templateCode, self::PAYMENT_TEMPLATES, true);
    }

    /**
     * Validate any transport copy request so a composer cannot silently
     * redirect BCC to a different address via untrusted outbox payload.
     */
    public static function assertMandatoryAddress(mixed $email): void
    {
        if (!is_string($email) || $email !== self::EMAIL) {
            throw new \InvalidArgumentException('Unexpected payment archive recipient');
        }
    }
}
