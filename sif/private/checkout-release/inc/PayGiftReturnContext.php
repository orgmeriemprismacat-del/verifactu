<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/** A session-held read capability, never an authorization to charge or issue. */
final class PayGiftReturnContext
{
    private const SESSION = 'PRISMA_PAY_RETURN';
    private const KEY = 'gift_return_v1';
    private const TTL = 86400;
    private const LIMIT = 20;

    public static function assertPayHost(): void
    {
        if (($_SERVER['HTTP_HOST'] ?? '') !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)) {
            throw new RuntimeException('RETURN_ORIGIN_INVALID', 403);
        }
    }

    /** Call only after canonical SIF intent validation, before any HTML/bank form. */
    public static function remember(array $intent, int $gift_id): string
    {
        self::assertPayHost();
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $sameOriginForm = $origin === 'null' && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($origin !== PrismaPayUrls::base() && !$sameOriginForm)) {
            throw new RuntimeException('RETURN_ORIGIN_INVALID', 403);
        }
        $order = $intent['ds_order'] ?? null;
        if ($gift_id < 1 || !is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !in_array($intent['gift_id'] ?? null, [$gift_id, (string) $gift_id], true)) {
            throw new RuntimeException('RETURN_IDENTITY_INVALID', 409);
        }
        self::open(false);
        try {
            $entries = $_SESSION[self::KEY] ?? [];
            if (!is_array($entries)) throw new RuntimeException('RETURN_SESSION_INVALID', 503);
            $now = time();
            foreach ($entries as $view => $entry) {
                if (!is_array($entry) || !is_int($entry['expires_at'] ?? null)
                    || $entry['expires_at'] <= $now) {
                    unset($entries[$view]);
                    continue;
                }
                if (($entry['ds_order'] ?? null) === $order && ($entry['gift_id'] ?? null) === $gift_id
                    && ($entry['origin'] ?? null) === PrismaPayUrls::base()) {
                    return (string) $view; // Same attempt, no sliding expiry.
                }
            }
            // The selector only authorizes a read of a TPV result. Keeping
            // twenty old selectors must not block a new, independently
            // authorised payment. Evict the oldest read-only view, not the
            // bank order, notification, payment or fiscal record.
            // Insertion order is stable in a PHP associative session array.
            while (count($entries) >= self::LIMIT) {
                array_shift($entries);
            }
            $view = bin2hex(random_bytes(16));
            $entries[$view] = ['ds_order' => $order, 'gift_id' => $gift_id,
                'origin' => PrismaPayUrls::base(), 'expires_at' => $now + self::TTL];
            $_SESSION[self::KEY] = $entries;
            return $view;
        } finally {
            if (!@session_write_close()) throw new RuntimeException('RETURN_SESSION_UNAVAILABLE', 503);
        }
    }

    /** @return array{ds_order:string,gift_id:int} No fallback to the latest attempt. */
    public static function resolve(mixed $view): array
    {
        self::assertPayHost();
        if (!is_string($view) || preg_match('/^[a-f0-9]{32}$/D', $view) !== 1) {
            throw new RuntimeException('RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        $cookie = $_COOKIE[self::SESSION] ?? null;
        if (!is_string($cookie) || preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) !== 1) {
            throw new RuntimeException('RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        self::open(true); // Release the session lock BEFORE calling the internal API.
        $entry = $_SESSION[self::KEY][$view] ?? null;
        if (!is_array($entry) || !is_int($entry['expires_at'] ?? null)
            || $entry['expires_at'] <= time() || ($entry['origin'] ?? null) !== PrismaPayUrls::base()
            || !is_string($entry['ds_order'] ?? null)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $entry['ds_order']) !== 1
            || !is_int($entry['gift_id'] ?? null) || $entry['gift_id'] < 1) {
            throw new RuntimeException('RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        return ['ds_order' => $entry['ds_order'], 'gift_id' => $entry['gift_id']];
    }

    private static function open(bool $readOnly): void
    {
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new RuntimeException('RETURN_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name(self::SESSION);
        // Explicitly select only this cookie, never the just-closed billing ID.
        $cookie = $_COOKIE[self::SESSION] ?? null;
        session_id(is_string($cookie) && preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) === 1 ? $cookie : '');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '',
            'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
        if (!@session_start(['read_and_close' => $readOnly])) {
            throw new RuntimeException('RETURN_SESSION_UNAVAILABLE', 503);
        }
    }
}
