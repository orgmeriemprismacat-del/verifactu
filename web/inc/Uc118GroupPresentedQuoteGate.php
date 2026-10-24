<?php
declare(strict_types=1);

/**
 * UC-118: evidence that the same WEB session was served a group summary
 * in a prior GET and submitted an explicit confirmation in a later POST.
 * This is NOT a fiscal quote journal or a substitute for UC-091's HMAC/locks.
 */
final class Uc118GroupPresentedQuoteGate
{
    private const SLOT = 'uc118_presented_quote_v1';
    private const TTL_SECONDS = 900;

    public static function present(array &$session, string $fingerprint, string $sessionId, int $now): string
    {
        self::assertMethod('GET');
        self::assertContext($fingerprint, $sessionId, $now);
        $token = bin2hex(random_bytes(32));
        $session[self::SLOT] = [
            'token_sha256' => hash('sha256', $token),
            'fingerprint' => $fingerprint,
            'session_sha256' => hash('sha256', $sessionId),
            'presented_at' => $now,
        ];
        return $token;
    }

    public static function verify(
        array $session, $token, $confirmation, string $fingerprint, string $sessionId, int $now
    ): void {
        self::assertMethod('POST');
        self::assertContext($fingerprint, $sessionId, $now);
        $stored = $session[self::SLOT] ?? null;
        if ($confirmation !== '1' || !is_string($token)
            || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1
            || !is_array($stored)
            || !is_string($stored['token_sha256'] ?? null)
            || !hash_equals($stored['token_sha256'], hash('sha256', $token))
            || !is_string($stored['fingerprint'] ?? null)
            || !hash_equals($stored['fingerprint'], $fingerprint)
            || !is_string($stored['session_sha256'] ?? null)
            || !hash_equals($stored['session_sha256'], hash('sha256', $sessionId))
            || !is_int($stored['presented_at'] ?? null)
            || $stored['presented_at'] <= 0
            || $stored['presented_at'] > $now
            || ($now - $stored['presented_at']) > self::TTL_SECONDS
        ) {
            throw new DomainException('UC118_GROUP_PRESENTATION_REQUIRED');
        }
    }

    public static function invalidate(array &$session): void
    {
        unset($session[self::SLOT]);
    }

    private static function assertContext(string $fingerprint, string $sessionId, int $now): void
    {
        if ($now < 1 || $sessionId === ''
            || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            throw new DomainException('UC118_GROUP_PRESENTATION_REQUIRED');
        }
    }

    private static function assertMethod(string $required): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== $required) {
            throw new DomainException('UC118_GROUP_PRESENTATION_REQUIRED');
        }
    }
}
