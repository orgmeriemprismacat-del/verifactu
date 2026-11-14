<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

/**
 * Browser transport only. A view/session cannot authorize billing, a charge,
 * a receipt or an invoice. Existing consumers still verify the access token.
 */
final class PayBrowserAccessSession
{
    private const NAME = 'PRISMA_PAY_BROWSER_ACCESS';
    private const KEY = 'access_views_v1';
    private const MAX_VIEWS = 32;
    private const TTL = 21600; // Reopen the original link after 6 hours.

    public static function remember(string $endpoint, string $token): string
    {
        self::assertEndpoint($endpoint);
        self::assertToken($token);
        self::open(false);
        try {
            $entries = $_SESSION[self::KEY] ?? [];
            if (!is_array($entries)) $entries = [];
            foreach ($entries as $view => $entry) {
                if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1
                    || !is_array($entry) || !is_int($entry['expires_at'] ?? null)
                    || $entry['expires_at'] <= time()) {
                    unset($entries[$view]);
                }
            }
            if (count($entries) >= self::MAX_VIEWS) {
                uasort($entries, static fn (array $a, array $b): int =>
                    ($a['created_at'] ?? 0) <=> ($b['created_at'] ?? 0));
                while (count($entries) >= self::MAX_VIEWS) array_shift($entries);
            }
            $view = bin2hex(random_bytes(8));
            $entries[$view] = [
                'endpoint' => $endpoint, 'token' => $token,
                'created_at' => time(), 'expires_at' => time() + self::TTL,
            ];
            $_SESSION[self::KEY] = $entries;
            return $view;
        } finally {
            if (!session_write_close()) {
                throw new \RuntimeException('PAY_BROWSER_SESSION_UNAVAILABLE', 503);
            }
        }
    }

    public static function resolve(string $endpoint, string $view): string
    {
        self::assertEndpoint($endpoint);
        if (preg_match('/^[a-f0-9]{16}$/D', $view) !== 1) {
            throw new \RuntimeException('PAY_BROWSER_VIEW_INVALID', 410);
        }
        $cookie = $_COOKIE[self::NAME] ?? null;
        if (!is_string($cookie) || preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) !== 1) {
            throw new \RuntimeException('PAY_BROWSER_SESSION_MISSING', 410);
        }
        self::open(true);
        $entry = $_SESSION[self::KEY][$view] ?? null;
        if (!is_array($entry) || ($entry['endpoint'] ?? null) !== $endpoint
            || !is_int($entry['expires_at'] ?? null) || $entry['expires_at'] <= time()
            || !is_string($entry['token'] ?? null)) {
            throw new \RuntimeException('PAY_BROWSER_VIEW_EXPIRED', 410);
        }
        self::assertToken($entry['token']);
        return $entry['token'];
    }

    private static function assertEndpoint(string $endpoint): void
    {
        if (!in_array($endpoint, array_values(PayBrowserPrivacy::TOKEN_ROUTES), true)) {
            throw new \RuntimeException('PAY_BROWSER_ENDPOINT_INVALID', 400);
        }
    }

    private static function assertToken(string $token): void
    {
        if ($token === '' || strlen($token) > 2048
            || preg_match('#^[A-Za-z0-9._~+/=-]+$#D', $token) !== 1) {
            throw new \RuntimeException('PAY_BROWSER_TOKEN_INVALID', 400);
        }
    }

    private static function open(bool $readOnly): void
    {
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new \RuntimeException('PAY_BROWSER_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::TTL);
        session_name(self::NAME);
        // Lax preserves links opened from email. Host-only, Secure and HttpOnly.
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'domain' => '',
            'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!@session_start(['read_and_close' => $readOnly])) {
            throw new \RuntimeException('PAY_BROWSER_SESSION_UNAVAILABLE', 503);
        }
    }
}
