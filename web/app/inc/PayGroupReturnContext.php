<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/RedsysGroupIntentSourceIdGuard.php');

/**
 * GRUP-only, PAY-session read capability. Never authorizes another charge.
 * No DS_ORDER, IDPAG, DNI or invoice UUID in the browser URL.
 */
final class PayGroupReturnContext
{
    private const SESSION = 'PRISMA_PAY_GROUP_RETURN';
    private const KEY = 'group_return_v1';
    private const TTL = 86400;
    private const LIMIT = 20;

    public static function assertPayHost(): void
    {
        if (($_SERVER['HTTP_HOST'] ?? '') !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)) {
            throw new RuntimeException('GROUP_RETURN_HOST_INVALID', 403);
        }
    }

    /** Check the same request before SIF intent creation and again at storage. */
    public static function assertSameOriginPost(): void
    {
        self::assertPayHost();
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $fetchSite = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($origin !== PrismaPayUrls::base()
                && !($origin === 'null' && $fetchSite === 'same-origin'))
            || ($fetchSite !== '' && $fetchSite !== 'same-origin')) {
            throw new RuntimeException('GROUP_RETURN_ORIGIN_INVALID', 403);
        }
    }

    /** After SIF intent validation only, while headers can still be written. */
    public static function remember(array $intent, int $idpag): string
    {
        self::assertSameOriginPost();
        $order = $intent['ds_order'] ?? null;
        $intentUuid = $intent['uuid_intent'] ?? null;
        if ($idpag <= 0 || !is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($intentUuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $intentUuid) !== 1
            || !in_array($intent['idpag'] ?? null, [$idpag, (string) $idpag], true)
            || ($intent['source_type'] ?? null) !== 'GRUP'
            || ($intent['currency'] ?? null) !== 'EUR'
            || ($intent['status'] ?? null) !== 'PENDING') {
            throw new RuntimeException('GROUP_RETURN_INTENT_INVALID', 409);
        }
        RedsysGroupIntentSourceIdGuard::assertMatches($idpag, $intent);
        self::open(false);
        try {
            $entries = $_SESSION[self::KEY] ?? [];
            if (!is_array($entries)) throw new RuntimeException('GROUP_RETURN_SESSION_INVALID', 503);
            $now = time();
            foreach ($entries as $view => $entry) {
                if (!is_array($entry) || !is_int($entry['expires_at'] ?? null)
                    || $entry['expires_at'] <= $now) {
                    unset($entries[$view]);
                    continue;
                }
                // Reusing DS_ORDER for another UUID or fiscal scope is an
                // identity contradiction, not a safe second browser attempt.
                if (($entry['ds_order'] ?? null) === $order
                    && (($entry['idpag'] ?? null) !== $idpag
                        || ($entry['uuid_intent'] ?? null) !== strtolower($intentUuid)
                        || ($entry['source_id'] ?? null) !== $intent['source_id']
                        || ($entry['origin'] ?? null) !== PrismaPayUrls::base())) {
                    throw new RuntimeException('GROUP_RETURN_ATTEMPT_CONFLICT', 409);
                }
                if (($entry['ds_order'] ?? null) === $order
                    && ($entry['idpag'] ?? null) === $idpag
                    && ($entry['uuid_intent'] ?? null) === strtolower($intentUuid)
                    && ($entry['source_id'] ?? null) === $intent['source_id']
                    && ($entry['origin'] ?? null) === PrismaPayUrls::base()
                    && is_string($view) && preg_match('/^[a-f0-9]{32}$/D', $view) === 1) {
                    return $view; // Same UUID-bound attempt, never renew its TTL.
                }
            }
            if (count($entries) >= self::LIMIT) {
                throw new RuntimeException('GROUP_RETURN_CONTEXT_LIMIT', 409);
            }
            $view = bin2hex(random_bytes(16));
            $entries[$view] = [
                'ds_order' => $order, 'idpag' => $idpag,
                'uuid_intent' => strtolower($intentUuid),
                'source_id' => $intent['source_id'],
                'origin' => PrismaPayUrls::base(),
                'expires_at' => $now + self::TTL,
            ];
            $_SESSION[self::KEY] = $entries;
            return $view;
        } finally {
            if (!@session_write_close()) throw new RuntimeException('GROUP_RETURN_SESSION_UNAVAILABLE', 503);
        }
    }

    /** @return array{ds_order:string,idpag:int,uuid_intent:string} Exact attempt; never "latest". */
    public static function resolve(mixed $view): array
    {
        self::assertPayHost();
        if (!is_string($view) || preg_match('/^[a-f0-9]{32}$/D', $view) !== 1) {
            throw new RuntimeException('GROUP_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        $cookie = $_COOKIE[self::SESSION] ?? null;
        if (!is_string($cookie) || preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) !== 1) {
            throw new RuntimeException('GROUP_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        self::open(true);
        $entry = $_SESSION[self::KEY][$view] ?? null;
        if (!is_array($entry) || !is_int($entry['expires_at'] ?? null)
            || $entry['expires_at'] <= time()
            || ($entry['origin'] ?? null) !== PrismaPayUrls::base()
            || !is_string($entry['ds_order'] ?? null)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $entry['ds_order']) !== 1
            || !is_int($entry['idpag'] ?? null) || $entry['idpag'] < 1
            // An old session without the immutable SIF intent UUID cannot
            // authorize a fresh status lookup for a different bank attempt.
            || !is_string($entry['uuid_intent'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $entry['uuid_intent']) !== 1
            || !is_string($entry['source_id'] ?? null)
            || preg_match(
                '/^IDPAG:' . preg_quote((string) $entry['idpag'], '/')
                    . '\\|PAID_BEFORE:(?:0|[1-9][0-9]{0,12})$/D',
                $entry['source_id']
            ) !== 1) {
            throw new RuntimeException('GROUP_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        // Remains private to PAY: the opaque browser URL contains no UUID.
        // The signed SIF status request can now verify this exact attempt.
        return ['ds_order' => $entry['ds_order'], 'idpag' => $entry['idpag'],
            'uuid_intent' => $entry['uuid_intent']];
    }

    private static function open(bool $readonly): void
    {
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new RuntimeException('GROUP_RETURN_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name(self::SESSION);
        $cookie = $_COOKIE[self::SESSION] ?? null;
        session_id(is_string($cookie)
            && preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) === 1 ? $cookie : '');
        // Lax permits a top-level bank return GET; this cookie is read-only,
        // host-only, Secure and HttpOnly. The selector still needs the session.
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'domain' => '',
            'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!@session_start(['read_and_close' => $readonly])) {
            throw new RuntimeException('GROUP_RETURN_SESSION_UNAVAILABLE', 503);
        }
    }
}
