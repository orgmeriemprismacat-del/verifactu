<?php

declare(strict_types=1);

/** UC090 private-proof only Secretariat boundary; no fiscal/money action. */
final class UC090SecretaryProofAccess
{
    public static function assertEnabled(): void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_PROOF_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC090_PROOF_DISABLED', 503);
        }
    }

    public static function actor(bool $verifiedSession): array
    {
        if (!$verifiedSession || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null) || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('UC090_SESSION_UNVERIFIED', 401);
        }
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user = @unserialize($_SESSION['usuari'], [
            'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64,
        ]);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        $allowed = array_values(array_filter(array_map('trim', explode(',',
            (string)(getenv('SIF_UC090_PROOF_SECRETARY_ROLES') ?: '')))));
        if ($allowed === [] || array_intersect($roles, $allowed) === []) {
            throw new RuntimeException('UC090_SECRETARY_ROLE_DENIED', 403);
        }
        return [$actor, $roles];
    }

    public static function csrf(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC090_SESSION_REQUIRED', 401);
        }
        $token = $_SESSION['csrf_uc090_proof'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['csrf_uc090_proof'] = $token;
        }
        return $token;
    }

    /** Call ONLY after validating the downloaded private bytes, size, SHA and MIME. */
    public static function markVerifiedDelivery(string $request, string $hash): void
    {
        self::assertProofIdentity($request, $hash);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC090_PRIVATE_SESSION_REQUIRED', 401);
        }
        // Keep only the most recently delivered case to avoid cross-case use
        // and unbounded sensitive review metadata in session storage.
        $_SESSION['uc090_proof_delivered'] = [
            $request => ['hash' => $hash, 'at' => time()],
        ];
    }

    /** An explicit human review needs this session's recent exact document. */
    public static function assertRecentlyDelivered(string $request, string $hash): void
    {
        self::assertProofIdentity($request, $hash);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC090_PRIVATE_SESSION_REQUIRED', 401);
        }
        $entry = $_SESSION['uc090_proof_delivered'][$request] ?? null;
        $now = time();
        if (!is_array($entry) || !is_string($entry['hash'] ?? null)
            || !hash_equals($entry['hash'], $hash)
            || !is_int($entry['at'] ?? null)
            || $entry['at'] > $now || $entry['at'] <= $now - 1800) {
            throw new RuntimeException('UC090_MANUAL_REVIEW_DELIVERY_REQUIRED', 409);
        }
    }

    public static function clearVerifiedDelivery(string $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['uc090_proof_delivered'][$request]);
        }
    }

    private static function assertProofIdentity(string $request, string $hash): void
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request) !== 1
            || preg_match('/^[a-f0-9]{64}$/D',$hash) !== 1) {
            throw new RuntimeException('UC090_PRIVATE_PROOF_IDENTITY_INVALID', 422);
        }
    }

    public static function assertCsrf(mixed $supplied): void
    {
        $expected = $_SESSION['csrf_uc090_proof'] ?? null;
        if (!is_string($expected) || !is_string($supplied)
            || !preg_match('/^[a-f0-9]{64}$/D', $expected)
            || !hash_equals($expected, $supplied)) {
            throw new RuntimeException('UC090_CSRF_DENIED', 403);
        }
    }
}
