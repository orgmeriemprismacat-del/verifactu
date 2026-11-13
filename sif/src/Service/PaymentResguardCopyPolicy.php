<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Mandatory internal archive recipient for confirmed payment notices.
 *
 * The old WEB checkout sent the SAME confirmation to the buyer and
 * resguard.gestio@formacio.prisma.cat. The new postpayment workers preserve
 * this as a BCC in the SAME PHPMailer SMTP transaction, not a competing
 * outbox/cron or a second payment-notification send.
 *
 * Development redirects customers to QA. A REAL archive delivery during
 * DEV/TEST/PRE requires explicit permission: no accidental external delivery
 * of synthetic invoices and student billing data from test environments.
 */
final class PaymentResguardCopyPolicy
{
    public const RECIPIENT = 'resguard.gestio@formacio.prisma.cat';
    public const NONPROD_ENABLE = 'SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED';

    /** True only for a confirmed payment notification owned by its worker. */
    public static function shouldArchive(string $environment, bool $paymentConfirmation): bool
    {
        if (!$paymentConfirmation) return false;
        if ($environment === 'production') return true;
        if (in_array($environment, ['development', 'test', 'preproduction'], true)) {
            return getenv(self::NONPROD_ENABLE) === '1';
        }
        return false;
    }

    /**
     * Supply only a code-owned mailbox: ignore browser/outbox-controlled email
     * strings, remote request data and any unvalidated SMTP recipient input.
     */
    public static function address(string $environment, bool $paymentConfirmation): ?string
    {
        return self::shouldArchive($environment, $paymentConfirmation)
            ? self::RECIPIENT : null;
    }

    public static function matchesRecipient(string $email): bool
    {
        return hash_equals(strtolower(trim($email)), self::RECIPIENT);
    }
}
