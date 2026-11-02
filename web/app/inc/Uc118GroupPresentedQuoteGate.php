<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * UC-118: evidence that the same WEB session was served a group summary
 * in a prior GET and submitted an explicit confirmation in a later POST.
 * This is NOT a fiscal quote journal or a substitute for UC-091's HMAC/locks.
 */
final class Uc118GroupPresentedQuoteGate
{
    private const SLOT = 'uc118_presented_quote_v1';
    private const TTL_SECONDS = 900;
    private const ACCEPTED_SLOT = 'uc118_accepted_academic_v1';
    private static ?string $activeProof = null;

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
        self::invalidate($session);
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
        unset($session[self::SLOT], $session[self::ACCEPTED_SLOT]);
        self::$activeProof = null;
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

    public static function captureAccepted(
        array &$session, array $context, array $academic, string $enrollmentType,
        mixed $token, mixed $confirmation, string $sessionId, int $now
    ): array {
        self::$activeProof = null;
        $scope = self::scope($context);
        $fingerprint = Uc118GroupPresentedQuoteGate::fingerprint(
            $scope['commercial_sha256'], $enrollmentType, $academic
        );
        Uc118GroupPresentedQuoteGate::verify(
            $session, $token, $confirmation, $fingerprint, $sessionId, $now
        );
        $proof = [
            'scope' => $scope,
            'academic' => $academic,
            'enrollment_type' => $enrollmentType,
            'token' => $token,
            'session_sha256' => hash('sha256', $sessionId),
            'accepted_at' => $now,
        ];
        $session[self::ACCEPTED_SLOT] = [
            'proof_sha256' => self::digest($proof),
            'accepted_at' => $now,
        ];
        return $proof;
    }

    /**
     * Entry is allowed only immediately after the verified POST. The final
     * transaction check uses that SAME server-recorded acceptance instant,
     * not a caller-rewritten clock and not the later end of a lock wait.
     */
    public static function verifyAccepted(
        array $session, mixed $proof, array $context, string $sessionId,
        int $now, bool $beforeCommit = false
    ): array {
        $scope = self::scope($context);
        $stored = $session[self::ACCEPTED_SLOT] ?? null;
        if (!is_array($proof) || !is_array($stored)
            || ($proof['scope'] ?? null) !== $scope
            || !is_array($proof['academic'] ?? null)
            || !is_string($proof['enrollment_type'] ?? null)
            || !is_string($proof['token'] ?? null)
            || !is_string($proof['session_sha256'] ?? null)
            || $sessionId === ''
            || !hash_equals(hash('sha256', $sessionId), $proof['session_sha256'])
            || !is_int($proof['accepted_at'] ?? null)
            || $proof['accepted_at'] < 1 || $proof['accepted_at'] > $now
            || ($stored['accepted_at'] ?? null) !== $proof['accepted_at']
            || (!$beforeCommit && $now - $proof['accepted_at'] > 60)
            || !is_string($stored['proof_sha256'] ?? null)
        ) {
            throw new DomainException('UC118_GROUP_ACADEMIC_CONSENT_INVALID');
        }
        $digest = self::digest($proof);
        if (!hash_equals($stored['proof_sha256'], $digest)
            || ($beforeCommit && self::$activeProof !== $digest)) {
            throw new DomainException('UC118_GROUP_ACADEMIC_CONSENT_INVALID');
        }
        // Still require the original GET in the current server session.
        // Clearing/replacing the presentation revokes this acceptance too.
        Uc118GroupPresentedQuoteGate::verify(
            $session, $proof['token'], '1',
            Uc118GroupPresentedQuoteGate::fingerprint(
                $scope['commercial_sha256'], $proof['enrollment_type'], $proof['academic']
            ),
            $sessionId, $proof['accepted_at']
        );
        if (!$beforeCommit) {
            self::$activeProof = $digest;
        }
        return $proof;
    }

    /** Caller is already in the existing RR transaction; do not BEGIN/COMMIT. */
    public static function verifyAcceptedLocked(
        mysqli $db, array $session, mixed $proof, array $context,
        string $sessionId, int $now
    ): void {
        $accepted = self::verifyAccepted($session, $proof, $context, $sessionId, $now, true);
        $scope = $accepted['scope'];
        require_once PrismaWebLayout::path('inc/Uc118GroupEditionDetailsReader.php');
        $locked = Uc118GroupEditionDetailsReader::read(
            $db, $scope['course'], $scope['year'], $scope['month'], $scope['price_id'], true
        );
        Uc118GroupEditionDetailsReader::assertUnchanged($accepted['academic'], $locked);
    }

    private static function scope(array $context): array
    {
        if (!is_string($context['request_key'] ?? null)
            || preg_match('/^[a-f0-9]{32}$/D', $context['request_key']) !== 1
            || !is_string($context['commercial_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $context['commercial_sha256']) !== 1
            || !is_string($context['course'] ?? null)
            || preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $context['course']) !== 1
            || !is_int($context['year'] ?? null)
            || $context['year'] < 2000 || $context['year'] > 2199
            || !is_string($context['month'] ?? null)
            || preg_match('/^[A-Za-z0-9]{1,2}$/D', $context['month']) !== 1
            || !is_int($context['price_id'] ?? null) || $context['price_id'] < 1) {
            throw new DomainException('UC118_GROUP_ACADEMIC_CONTEXT_INVALID');
        }
        $scope = [];
        foreach (['request_key', 'commercial_sha256', 'course', 'year', 'month', 'price_id'] as $field) {
            $scope[$field] = $context[$field];
        }
        return $scope;
    }

    private static function digest(array $proof): string
    {
        return hash('sha256', json_encode(
            $proof, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }
}
