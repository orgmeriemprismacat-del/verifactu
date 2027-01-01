<?php
declare(strict_types=1);

/**
 * One-time browser handoff created ONLY by a freshly committed WEB enrollment.
 * The normal bookmarkable confirmation/payment URL never issues this ticket.
 * Do not persist the ticket in localStorage, sessionStorage, links or logs.
 */
final class FreshConfirmationTicket
{
    public static function enabled(): bool
    {
        if (getenv('SIF_ENV') === 'production') {
            $secret = (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET');
            return getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1'
                && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'
                && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1'
                && getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0'
                && strlen(trim($secret)) >= 32 && strpbrk($secret, '<>') === false;
        }
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1';
    }

    private static function accepts(string $source): bool
    {
        if (!self::enabled()) return false;
        if (getenv('SIF_ENV') !== 'production') return true;
        $sources = array_map('trim', explode(',', (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES')));
        if (!in_array($source, $sources, true)) return false;
        return match ($source) {
            'CURS' => getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1',
            'PACK' => getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') === '1',
            'GRUP' => getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') === '1',
            default => false,
        };
    }

    public static function issue(string $source, int $idpag, int $idInsc, string $receipt): ?string
    {
        if (!self::accepts($source)) return null;
        $prefix = ['CURS' => 'uc107v2.', 'PACK' => 'v2.', 'GRUP' => 'gc2.', 'TALLER' => 'uc107v2.', 'REGAL' => 'v2.'][$source] ?? null;
        if ($prefix === null || $idpag <= 0 || $idInsc <= 0
            || !str_starts_with($receipt, $prefix) || strlen($receipt) > 2048) {
            throw new RuntimeException('FRESH_CONFIRMATION_ISSUE_SCOPE_INVALID');
        }
        $secret = (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET');
        if (strlen($secret) < 32) {
            throw new RuntimeException('FRESH_CONFIRMATION_SECRET_NOT_CONFIGURED');
        }
        $payload = implode('.', [
            'fc1', $source, (string) $idpag, (string) $idInsc,
            (string) time(), bin2hex(random_bytes(16)), hash('sha256', $receipt),
        ]);
        return $payload . '.' . rtrim(strtr(base64_encode(
            hash_hmac('sha256', (getenv('SIF_ENV') === 'production' ? 'PRISMA|FRESH_CONFIRMATION|production|' : 'PRISMA|FRESH_CONFIRMATION|').$payload, $secret, true)
        ), '+/', '-_'), '=');
    }
}
