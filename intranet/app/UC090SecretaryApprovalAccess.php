<?php

declare(strict_types=1);

/** UC090 approval-only Secretariat boundary; not refund or fiscal consent. */
final class UC090SecretaryApprovalAccess
{
    public static function assertEnabled(): void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_APPROVAL_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC090_APPROVAL_DISABLED', 503);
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
            (string)(getenv('SIF_UC090_APPROVAL_SECRETARY_ROLES') ?: '')))));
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
        $token = $_SESSION['csrf_uc090_approval'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['csrf_uc090_approval'] = $token;
        }
        return $token;
    }

    public static function assertCsrf(mixed $supplied): void
    {
        $expected = $_SESSION['csrf_uc090_approval'] ?? null;
        if (!is_string($expected) || !is_string($supplied)
            || !preg_match('/^[a-f0-9]{64}$/D', $expected)
            || !hash_equals($expected, $supplied)) {
            throw new RuntimeException('UC090_CSRF_DENIED', 403);
        }
    }
}
