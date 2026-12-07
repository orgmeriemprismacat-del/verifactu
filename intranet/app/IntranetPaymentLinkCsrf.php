<?php
declare(strict_types=1);

/** CSRF token for the authenticated INTRA DEV payment-link page. */
final class IntranetPaymentLinkCsrf
{
    public const SESSION_KEY = 'csrf_sif_link_admin';
    public const BODY_KEY = 'csrf_token';
    public const ERROR_CODE = 'INTRA_PAYMENT_LINK_CSRF_INVALID';

    public static function issue(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Sessió de la intranet no autoritzada', 401);
        }
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!self::isToken($token)) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }
        return $token;
    }

    /**
     * Null means accepted. Both transports, if present, MUST match the same
     * session-bound token. Body-only is for proxies that omit custom headers;
     * header-only remains compatible with already-open browser tabs.
     * Caller MUST first authenticate, verify current apartats roles and origin.
     */
    public static function rejectionReason(mixed $expected, mixed $header, mixed $body): ?string
    {
        if (!self::isToken($expected)) return 'SESSION_TOKEN_MISSING';
        if ($header === null && $body === null) return 'TOKEN_NOT_DELIVERED';
        if ($header !== null) {
            if (!self::isToken($header)) return 'HEADER_MALFORMED';
            if (!hash_equals($expected, $header)) return 'HEADER_MISMATCH';
        }
        if ($body !== null) {
            if (!self::isToken($body)) return 'BODY_MALFORMED';
            if (!hash_equals($expected, $body)) return 'BODY_MISMATCH';
        }
        return null;
    }

    private static function isToken(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
