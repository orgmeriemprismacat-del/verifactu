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
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_FRESH_CONFIRMATION_SESSION_ENABLED') === '1';
    }

    private static function sourceSelected(string $source): bool
    {
        if (!self::enabled()) return false;
        $raw = getenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES');
        // Explicit empty/invalid configuration disables fresh access.
        // Missing configuration defaults to the initial CURS/PACK rollout.
        $sources = $raw === false ? ['CURS', 'PACK'] : array_map('trim', explode(',', $raw));
        $known = ['CURS', 'PACK', 'GRUP', 'TALLER', 'REGAL'];
        return array_diff($sources, $known) === [] && in_array($source, $sources, true);
    }

    public static function issue(string $source, int $idpag, int $idInsc, string $receipt): ?string
    {
        if (!self::enabled()) return null;
        $prefix = ['CURS' => 'uc107v2.', 'PACK' => 'v2.', 'GRUP' => 'gc2.', 'TALLER' => 'uc107v2.', 'REGAL' => 'v2.'][$source] ?? null;
        if ($prefix === null || $idpag <= 0 || $idInsc <= 0
            || !str_starts_with($receipt, $prefix) || strlen($receipt) > 2048) {
            throw new RuntimeException('FRESH_CONFIRMATION_ISSUE_SCOPE_INVALID');
        }
        if (!self::sourceSelected($source)) return null;
        $secret = (string) getenv('SIF_FRESH_CONFIRMATION_SESSION_SECRET');
        if (strlen($secret) < 32) {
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
