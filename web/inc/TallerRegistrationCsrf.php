<?php
declare(strict_types=1);

/**
 * WEB-only token for the public TALLER registration form. It is unrelated to
 * the PAY billing-confirmation nonce or to a Redsys payment authorization.
 */
final class TallerRegistrationCsrf
{
    private const KEY = 'uc014a_taller_registration_csrf_v1';
    private const ATTEMPTS_KEY = 'uc014a_taller_registration_attempts_v1';
    private const TTL = 1800;
    private const MAX_ATTEMPTS = 5;
    private const WINDOW = 600;

    public static function issue(): string
    {
        self::openSession();
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::KEY] = [
            'digest' => hash('sha256', $token),
            'expires_at' => time() + self::TTL,
        ];
        session_write_close();
        return $token;
    }

    /**
     * A new submission is a state-changing POST, never a GET carrying PII.
     * Consume the nonce before the legacy INSERT; a retry must reload the form.
     * The request rate bound is supplementary, not a substitute for an edge WAF.
     */
    public static function verifyRequest(string $method, array $posted, array $server): void
    {
        if ($method !== 'POST') {
            throw new RuntimeException('TALLER_REGISTRATION_POST_REQUIRED');
        }
        $origin = (string) ($server['HTTP_ORIGIN'] ?? '');
        $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
        $fetchSite = strtolower((string) ($server['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($host === '' || preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/D', $host) !== 1
            || ($origin !== '' && !hash_equals('https://' . $host, strtolower($origin)))
            || ($fetchSite !== '' && $fetchSite !== 'same-origin')) {
            throw new RuntimeException('TALLER_REGISTRATION_ORIGIN_DENIED');
        }

        $token = $posted['registration_csrf'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            throw new RuntimeException('TALLER_REGISTRATION_CSRF_MISSING');
        }
        self::openSession();
        try {
            $entry = $_SESSION[self::KEY] ?? null;
            $valid = is_array($entry)
                && is_string($entry['digest'] ?? null)
                && (int) ($entry['expires_at'] ?? 0) > time()
                && hash_equals($entry['digest'], hash('sha256', $token));
            if (!$valid) {
                throw new RuntimeException('TALLER_REGISTRATION_CSRF_INVALID');
            }

            $attempts = array_values(array_filter(
                (array) ($_SESSION[self::ATTEMPTS_KEY] ?? []),
                static fn ($timestamp): bool => is_int($timestamp) && $timestamp > time() - self::WINDOW
            ));
            if (count($attempts) >= self::MAX_ATTEMPTS) {
                throw new RuntimeException('TALLER_REGISTRATION_RATE_LIMIT');
            }
            $attempts[] = time();
            $_SESSION[self::ATTEMPTS_KEY] = $attempts;
            unset($_SESSION[self::KEY]);
        } finally {
            session_write_close();
        }
    }

    private static function openSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (headers_sent()) {
            throw new RuntimeException('TALLER_REGISTRATION_SESSION_HEADERS_SENT');
        }
        ini_set('session.use_strict_mode', '1');
        session_name('prisma_taller_registration');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new RuntimeException('TALLER_REGISTRATION_SESSION_FAILED');
        }
    }
}
