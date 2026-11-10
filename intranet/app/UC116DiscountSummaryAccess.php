<?php
declare(strict_types=1);

/**
 * UC-116 metadata only. No separate role allowlist: section permissions are
 * resolved from intra_dev.apartats for the route that exposes the data.
 * Private evidence/case grants and commercial decisions are separate.
 */
final class UC116DiscountSummaryAccess
{
    public static function actor(
        bool $sessionRechecked,
        string $page = '/alumnes/mostrar-alumne/'
    ): array {
        if (!in_array($page, [
            '/alumnes/mostrar-alumne/',
            '/alumnes/validar-descomptes/',
        ], true)) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_ROUTE_UNKNOWN', 403);
        }
        if ($page === '/alumnes/validar-descomptes/') {
            require_once __DIR__ . '/IntranetDiscountSectionAccess.php';
            return IntranetDiscountSectionAccess::actor($sessionRechecked, 'READ');
        }
        if (!$sessionRechecked || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_SESSION_REQUIRED', 401);
        }
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        $user = @unserialize($_SESSION['usuari'], [
            'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64,
        ]);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        LegacyInvoiceReadAuthorization::assertCanView($user, $page);
        return [$actor, $roles];
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_SESSION_REQUIRED', 401);
        }
        $value = $_SESSION['csrf_uc116_discount_summary'] ?? null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            $value = bin2hex(random_bytes(32));
            $_SESSION['csrf_uc116_discount_summary'] = $value;
        }
        return $value;
    }

    public static function assertCsrf(mixed $supplied): void
    {
        $expected = $_SESSION['csrf_uc116_discount_summary'] ?? null;
        if (!is_string($supplied) || !is_string($expected)
            || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || !hash_equals($expected, $supplied)) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_CSRF_REQUIRED', 403);
        }
    }

    public static function id(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1
            || (int) $value > 2147483647) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_ID_INVALID', 422);
        }
        return (int) $value;
    }
}
