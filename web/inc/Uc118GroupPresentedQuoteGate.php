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

    /**
     * UC118: bind the actual GET academic edition to the random bearer.
     * Price can stay fixed while DATAI/DATAF/HORES/DATA_RESOL change.
     * No PII, secret or token is stored in this digest.
     *
     * @param array{0:string,1:string,2:int|float|string,3:?string} $academic
     */
    public static function fingerprint(string $offerSha256, string $enrollmentType, array $academic): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $offerSha256) !== 1
            || !in_array($enrollmentType, ['grup', 'centre-escolar'], true)
            || !array_is_list($academic) || count($academic) !== 4
            || !is_string($academic[0]) || !is_string($academic[1])
            || $academic[0] === '' || $academic[1] === ''
            || !(is_string($academic[2]) || is_int($academic[2]) || is_float($academic[2]))
            || preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', (string) $academic[2]) !== 1
            || ($academic[3] !== null && !is_string($academic[3]))) {
            throw new DomainException('UC118_GROUP_PRESENTATION_REQUIRED');
        }
        return hash('sha256', json_encode([
            'commercial_sha256' => $offerSha256,
            'enrollment_type' => $enrollmentType,
            'academic' => [
                $academic[0], $academic[1], (string) $academic[2], $academic[3],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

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
