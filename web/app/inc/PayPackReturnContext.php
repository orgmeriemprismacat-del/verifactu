<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/** A PAY-session read-only capability, bound to one validated SIF PACK intent. */
final class PayPackReturnContext
{
    private const SESSION = 'PRISMA_PAY_PACK_RETURN';
    private const KEY = 'pack_return_v1';
    private const TTL = 43200;
    private const LIMIT = 20;

    public static function assertPayHost(): void
    {
        if (($_SERVER['HTTP_HOST'] ?? '') !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)) {
            throw new RuntimeException('PACK_RETURN_HOST_INVALID', 403);
        }
    }

    /**
     * PAY browser handoff: validate Host + Origin + Fetch-Site BEFORE any
     * SIF intent is created, including when billing confirmation is flag-OFF.
     * This must remain the exact predicate used later by remember().
     */
    public static function assertSameOriginPost(): void
    {
        self::assertPayHost();
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $fetchSite = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
        $sameOriginForm = $origin === 'null' && $fetchSite === 'same-origin';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($origin !== PrismaPayUrls::base() && !$sameOriginForm)
            || ($fetchSite !== '' && $fetchSite !== 'same-origin')) {
            throw new RuntimeException('PACK_RETURN_ORIGIN_INVALID', 403);
        }
    }

    /** Only after the server has validated the canonical SIF intent response. */
    public static function remember(array $intent, int $idpag): string
    {
        if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
            throw new RuntimeException('PACK_RETURN_DISABLED', 503);
        }
        self::assertSameOriginPost();
        $dsOrder = $intent['ds_order'] ?? null;
        if ($idpag < 1 || !is_string($dsOrder)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1
            || ($intent['source_type'] ?? null) !== 'PACK'
            || !in_array($intent['idpag'] ?? null, [$idpag, (string) $idpag], true)
            || !is_string($intent['uuid_intent'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $intent['uuid_intent']) !== 1
            || ($intent['status'] ?? null) !== 'PENDING') {
            throw new RuntimeException('PACK_RETURN_INTENT_INVALID', 409);
        }
        self::open(false);
        try {
            $entries = $_SESSION[self::KEY] ?? [];
            if (!is_array($entries)) throw new RuntimeException('PACK_RETURN_SESSION_INVALID', 503);
            $now = time();
            $intentUuid = strtolower($intent['uuid_intent']);
            foreach ($entries as $view => $entry) {
                if (!is_array($entry) || !is_int($entry['expires_at'] ?? null)
                    || $entry['expires_at'] <= $now) {
                    unset($entries[$view]);
                    continue;
                }
                // Idempotent handoff for precisely the SAME confirmed SIF
                // intent, without refreshing its original read-capability TTL.
                // A different UUID never inherits the previous selector, even
                // if a provider incorrectly reuses the same DS_ORDER/IDPAG.
                if (($entry['ds_order'] ?? null) === $dsOrder
                    && ($entry['idpag'] ?? null) === $idpag
                    && ($entry['uuid_intent'] ?? null) === $intentUuid
                    && ($entry['source_type'] ?? null) === 'PACK'
                    && ($entry['origin'] ?? null) === PrismaPayUrls::base()
                    && is_string($view) && preg_match('/^[a-f0-9]{32}$/D', $view) === 1) {
                    return $view;
                }
            }
            if (count($entries) >= self::LIMIT) throw new RuntimeException('PACK_RETURN_SESSION_LIMIT', 409);
            do { $view = bin2hex(random_bytes(16)); } while (isset($entries[$view]));
            $entries[$view] = [
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'source_type' => 'PACK',
                'uuid_intent' => strtolower($intent['uuid_intent']),
                'origin' => PrismaPayUrls::base(),
                'expires_at' => $now + self::TTL,
            ];
            $_SESSION[self::KEY] = $entries;
            return $view;
        } finally {
            if (!@session_write_close()) throw new RuntimeException('PACK_RETURN_SESSION_UNAVAILABLE', 503);
        }
    }

    /** No fallback to a different attempt, including a reused DS_ORDER/IDPAG. */
    public static function resolve(mixed $view): array
    {
        if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
            throw new RuntimeException('PACK_RETURN_DISABLED', 503);
        }
        self::assertPayHost();
        if (!is_string($view) || preg_match('/^[a-f0-9]{32}$/D', $view) !== 1) {
            throw new RuntimeException('PACK_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        $cookie = $_COOKIE[self::SESSION] ?? null;
        if (!is_string($cookie) || preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) !== 1) {
            throw new RuntimeException('PACK_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        self::open(true);
        $entry = $_SESSION[self::KEY][$view] ?? null;
        if (!is_array($entry) || !is_int($entry['expires_at'] ?? null)
            || $entry['expires_at'] <= time() || ($entry['origin'] ?? null) !== PrismaPayUrls::base()
            || ($entry['source_type'] ?? null) !== 'PACK'
            || !is_string($entry['ds_order'] ?? null)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $entry['ds_order']) !== 1
            || !is_int($entry['idpag'] ?? null) || $entry['idpag'] < 1
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', (string) ($entry['uuid_intent'] ?? ''))) {
            throw new RuntimeException('PACK_RETURN_CONTEXT_UNAVAILABLE', 410);
        }
        return ['ds_order' => $entry['ds_order'], 'idpag' => $entry['idpag'],
            'uuid_intent' => $entry['uuid_intent']];
    }

    private static function open(bool $readonly): void
    {
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new RuntimeException('PACK_RETURN_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name(self::SESSION);
        $cookie = $_COOKIE[self::SESSION] ?? null;
        session_id(is_string($cookie) && preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) === 1 ? $cookie : '');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'domain' => '',
            // Browser returns from the external bank with a top-level GET.
            // This isolated read-only cookie must survive that navigation;
            // the 128-bit selector is still required separately.
            'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!@session_start(['read_and_close' => $readonly])) {
            throw new RuntimeException('PACK_RETURN_SESSION_UNAVAILABLE', 503);
        }
    }
}
