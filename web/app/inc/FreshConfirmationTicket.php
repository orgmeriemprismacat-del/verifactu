<?php
declare(strict_types=1);

/**
 * One-time browser handoff created ONLY by a freshly committed WEB enrollment.
 * The normal bookmarkable confirmation/payment URL never issues this ticket.
 * Do not persist the ticket in localStorage, sessionStorage, links or logs.
 */
final class FreshConfirmationTicket
{
    public static function enabled(?string $source = null): bool
    {
        if (getenv('SIF_ENV') === 'development') {
            return getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1';
        }
        return $source === 'REGAL' && getenv('SIF_ENV') === 'production'
            && getenv('SIF_FRESH_GIFT_SESSION_PROD_ENABLED') === '1'
            && getenv('SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED') === '1'
            && getenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') === '1'
            && getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') === '1';
    }

    public static function issue(string $source, int $idpag, int $idInsc, string $receipt): ?string
    {
        if (!self::enabled($source)) return null;
        $prefix = ['CURS' => 'uc107v2.', 'PACK' => 'v2.', 'GRUP' => 'gc2.', 'TALLER' => 'uc107v2.', 'REGAL' => 'v2.'][$source] ?? null;
        if ($prefix === null || $idpag <= 0 || $idInsc <= 0
            || !str_starts_with($receipt, $prefix) || strlen($receipt) > 2048) {
            throw new RuntimeException('FRESH_CONFIRMATION_ISSUE_SCOPE_INVALID');
        }
        $secret = (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET');
        if (strlen($secret) < 32 || str_contains($secret, '<') || str_contains($secret, '>')) {
            throw new RuntimeException('FRESH_CONFIRMATION_SECRET_NOT_CONFIGURED');
        }
        $payload = implode('.', [
            'fc1', $source, (string) $idpag, (string) $idInsc,
            (string) time(), bin2hex(random_bytes(16)), hash('sha256', $receipt),
        ]);
        return $payload . '.' . rtrim(strtr(base64_encode(
            hash_hmac('sha256', "PRISMA|FRESH_CONFIRMATION|".$payload, $secret, true)
        ), '+/', '-_'), '=');
    }
}
