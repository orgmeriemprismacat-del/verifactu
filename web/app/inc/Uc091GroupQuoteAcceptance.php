<?php
declare(strict_types=1);

/** Server-authenticated HMAC for a frozen commercial quote.
 * A token alone is NOT proof that the customer saw or accepted the offer:
 * use Uc091GroupQuotePresentationGate to bind a displayed summary (GET)
 * to a distinct authenticated confirmation (POST) with CSRF checks.
 * The caller must establish the commercial composition and tariff before
 * display (UC118 groupQuotedSnapshotHash). The POST-only enrollment payload
 * may be completed later and is independently checked by the WEB journal.
 * Never issue a fresh quote token inside the final submission POST.
 * No payment, billing or fiscal side effects.
 */
final class Uc091GroupQuoteAcceptance
{
    public static function issue(array $quote, string $requestKey, string $sessionId,
        string $secret, int $now, int $ttl = 900): string
    {
        self::context($requestKey, $sessionId, $secret);
        if ($now < 1 || $ttl < 1 || $ttl > 3600) {
            throw new InvalidArgumentException('UC091 invalid acceptance lifetime');
        }
        $payload = [
            'version' => isset($quote['group_quoted_snapshot_sha256']) ? 2 : 1,
            'request_key' => $requestKey,
            'session_sha256' => hash('sha256', $sessionId),
            'quote_sha256' => self::quoteHash($quote),
            'issued_at' => $now,
            'expires_at' => $now + $ttl,
        ];
        $body = self::base64url(json_encode($payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $body . '.' . self::base64url(hash_hmac('sha256', $body, $secret, true));
    }

    public static function verify(string $token, array $serverQuote, string $requestKey,
        string $sessionId, string $secret, int $now): void
    {
        self::context($requestKey, $sessionId, $secret);
        if ($now < 1 || strlen($token) > 2048
            || preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $token) !== 1) {
            throw new DomainException('UC091 invalid quote acceptance token');
        }
        [$body, $signature] = explode('.', $token, 2);
        $sig = self::decode($signature);
        if ($sig === null || strlen($sig) !== 32
            || !hash_equals(hash_hmac('sha256', $body, $secret, true), $sig)) {
            throw new DomainException('UC091 quote acceptance HMAC mismatch');
        }
        $decoded = self::decode($body);
        if ($decoded === null) throw new DomainException('UC091 malformed quote acceptance');
        try {
            $data = json_decode($decoded, true, 20, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new DomainException('UC091 malformed quote acceptance', 0, $e);
        }
        if (!is_array($data)
            || ($data['version'] ?? null) !== (isset($serverQuote['group_quoted_snapshot_sha256']) ? 2 : 1)
            || ($data['request_key'] ?? null) !== $requestKey
            || !is_string($data['session_sha256'] ?? null)
            || !hash_equals(hash('sha256', $sessionId), $data['session_sha256'])
            || !is_string($data['quote_sha256'] ?? null)
            || !hash_equals(self::quoteHash($serverQuote), $data['quote_sha256'])
            || !is_int($data['issued_at'] ?? null)
            || !is_int($data['expires_at'] ?? null)
            || $data['issued_at'] > $now + 30
            || $data['expires_at'] < $now
            || $data['expires_at'] <= $data['issued_at']
            || $data['expires_at'] - $data['issued_at'] > 3600) {
            throw new DomainException('UC091 quote acceptance mismatch or expired');
        }
    }

    private static function quoteHash(array $quote): string
    {
        foreach (['pricing', 'participant', 'edition'] as $field) {
            if (!is_array($quote[$field] ?? null)) {
                throw new DomainException('UC091 acceptance requires a server-side price');
            }
        }
        if (!is_string($quote['quoted_at'] ?? null) || !is_string($quote['group_total'] ?? null)) {
            throw new DomainException('UC091 acceptance quote incomplete');
        }
        $canonical = [
            'edition' => $quote['edition'], 'pricing' => $quote['pricing'],
            'participant' => $quote['participant'], 'group_total' => $quote['group_total'],
            'quoted_at' => $quote['quoted_at'],
        ];
        // The final enrollment PAYLOAD_SHA256 can include comments/mailing
        // only known at POST. The UC-118 summary already pins the earlier
        // commercial identity as groupQuotedSnapshotHash (members, edition,
        // price and price ID). Sign THAT identity for the displayed offer.
        // The final enrollment payload hash is separately verified by the
        // journal against group_enrollment_attempts during COMMIT.
        $commercial = $quote['group_quoted_snapshot_sha256'] ?? null;
        if ($commercial !== null) {
            if (!is_string($commercial)
                || preg_match('/^[a-f0-9]{64}$/D', $commercial) !== 1) {
                throw new DomainException('UC091 invalid presented commercial identity');
            }
            $canonical['group_quoted_snapshot_sha256'] = $commercial;
        } else {
            // Backward-compatible internal pure contract; new WEB summary
            // presentations must always use group_quoted_snapshot_sha256.
            if (!is_string($quote['group_payload_sha256'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $quote['group_payload_sha256']) !== 1) {
                throw new DomainException('UC091 acceptance requires bound enrollment composition');
            }
            $canonical['group_payload_sha256'] = $quote['group_payload_sha256'];
        }
        ksort($canonical, SORT_STRING);
        return hash('sha256', json_encode($canonical,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private static function context(string $key, string $session, string $secret): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $key) !== 1
            || $session === '' || strlen($secret) < 32) {
            throw new InvalidArgumentException('UC091 acceptance server context unavailable');
        }
    }

    private static function base64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function decode(string $value): ?string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1) return null;
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        return $decoded === false || self::base64url($decoded) !== $value ? null : $decoded;
    }
}
