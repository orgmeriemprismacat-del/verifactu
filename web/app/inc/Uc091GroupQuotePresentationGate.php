<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc091GroupQuoteAcceptance.php');

/**
 * Two-request WEB commercial quote handshake, with server-owned session state.
 * A quote must first be displayed by the server in GET; the later POST must
 * present the SAME token and the identical authoritative group composition.
 * This does not perform CSRF, fiscal-recipient authorization, or invoice work.
 */
final class Uc091GroupQuotePresentationGate
{
    private const SLOT = 'uc091_presented_group_quote_v2';

    public static function present(
        array &$session, array $serverQuote, string $requestKey,
        string $authenticatedSessionId, string $secret, int $now
    ): string {
        self::requireMethod('GET');
        self::requirePayload($serverQuote);
        $token = Uc091GroupQuoteAcceptance::issue(
            $serverQuote, $requestKey, $authenticatedSessionId, $secret, $now
        );
        // Only references, not the bearer token, session ID or the HMAC key.
        $session[self::SLOT] = [
            'request_key' => $requestKey,
            'commercial_sha256' => $serverQuote['group_quoted_snapshot_sha256'],
            'token_sha256' => hash('sha256', $token),
            'session_sha256' => hash('sha256', $authenticatedSessionId),
            'presented_at' => $now,
            'quoted_at' => $serverQuote['quoted_at'] ?? null,
        ];
        return $token;
    }

    public static function verifySubmitted(
        array $session, string $token, array $currentServerQuote,
        string $requestKey, string $authenticatedSessionId,
        string $secret, int $now
    ): array {
        self::requireMethod('POST');
        self::requirePayload($currentServerQuote);
        $stored = $session[self::SLOT] ?? null;
        if (!is_array($stored)
            || !is_string($stored['request_key'] ?? null)
            || !hash_equals($stored['request_key'], $requestKey)
            || !is_string($stored['session_sha256'] ?? null)
            || !hash_equals($stored['session_sha256'], hash('sha256', $authenticatedSessionId))
            || !is_string($stored['commercial_sha256'] ?? null)
            || !hash_equals($stored['commercial_sha256'], $currentServerQuote['group_quoted_snapshot_sha256'])
            || !is_string($stored['token_sha256'] ?? null)
            || !hash_equals($stored['token_sha256'], hash('sha256', $token))
            || !is_string($stored['quoted_at'] ?? null)
            || !is_int($stored['presented_at'] ?? null)
            || $stored['presented_at'] > $now
            || $now - $stored['presented_at'] > 900
        ) {
            throw new DomainException('UC091 offer was not previously displayed in this session');
        }
        // The DB clock advances between GET and POST. Recreate only the
        // displayed timestamp from trusted session state; all commercial
        // amounts/edition/member identity still come from the fresh quote.
        $displayedAtQuote = $currentServerQuote;
        $displayedAtQuote['quoted_at'] = $stored['quoted_at'];
        Uc091GroupQuoteAcceptance::verify(
            $token, $displayedAtQuote, $requestKey,
            $authenticatedSessionId, $secret, $now
        );
        // Only the server-validated version carries the displayed timestamp.
        // The final group_payload_sha256, when present on POST, is NOT signed
        // by the GET token: the enrollment journal authenticates it separately.
        // Deliberately no session mutation. The existing enrollment journal
        // supplies idempotency and handles ambiguous COMMIT and retry.
        return $displayedAtQuote;
    }

    public static function invalidate(array &$session): void
    {
        unset($session[self::SLOT]);
    }

    private static function requireMethod(string $required): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== $required) {
            throw new DomainException('UC091 display and acceptance require distinct HTTP requests');
        }
    }

    private static function requirePayload(array $quote): void
    {
        if (!is_string($quote['group_quoted_snapshot_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $quote['group_quoted_snapshot_sha256']) !== 1) {
            throw new DomainException('UC091 summary requires UC118 stable commercial composition');
        }
    }
}
