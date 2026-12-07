<?php

declare(strict_types=1);

/** Session gate only. SIF independently requires both case and canonical fiscal ACLs. */
final class UC090SecretaryFiscalAccess
{
    public static function assertEnabled(): void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || getenv('SIF_UC090_FISCAL_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC090_FISCAL_DISABLED', 503);
        }
    }
    public static function actor(bool $verifiedSession): array
    {
        require_once __DIR__ . '/UC090SecretaryApprovalAccess.php';
        [$actor, $roles] = UC090SecretaryApprovalAccess::actor($verifiedSession);
        $allowed = array_values(array_filter(array_map('trim', explode(',',
            (string)(getenv('SIF_UC090_FISCAL_SECRETARY_ROLES') ?: '')))));
        if ($allowed === [] || array_intersect($roles, $allowed) === []) {
            throw new RuntimeException('UC090_FISCAL_ROLE_DENIED', 403);
        }
        return [$actor, $roles];
    }
    public static function csrf(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) throw new RuntimeException('UC090_SESSION_REQUIRED', 401);
        $token = $_SESSION['csrf_uc090_fiscal'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32)); $_SESSION['csrf_uc090_fiscal'] = $token;
        }
        return $token;
    }
    public static function assertCsrf(mixed $supplied): void
    {
        $expected = $_SESSION['csrf_uc090_fiscal'] ?? null;
        if (session_status() !== PHP_SESSION_ACTIVE || !is_string($expected) || !is_string($supplied)
            || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1 || !hash_equals($expected, $supplied)) {
            throw new RuntimeException('UC090_CSRF_DENIED', 403);
        }
    }
}
