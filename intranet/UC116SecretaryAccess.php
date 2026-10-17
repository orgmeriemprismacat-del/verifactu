<?php
declare(strict_types=1);

/** UC116 session/role gate: never derive the identity from a request parameter. */
final class UC116SecretaryAccess
{
    public static function assertEnabled(): void
    {
        if (!in_array((string) getenv('SIF_ENV'), ['development','preproduction'], true)
            || getenv('SIF_UC116_SECRETARIA_ENABLED') !== '1') {
            throw new \RuntimeException('UC116_SECRETARY_CHANNEL_DISABLED', 503);
        }
    }

    /** Called after inc/comprovarSessio.php revalidated the current account. */
    public static function actor(bool $configOk): array
    {
        if (!$configOk || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new \RuntimeException('UC116_SECRETARY_SESSION_REQUIRED', 401);
        }
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user = @unserialize($_SESSION['usuari'], [
            'allowed_classes'=>[Usuari::class, Text::class], 'max_depth'=>64,
        ]);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        $allowed = array_values(array_filter(array_map(
            static fn(string $v): string => strtoupper(trim($v)),
            explode(',', (string) (getenv('SIF_UC116_SECRETARIA_ROLES') ?: ''))
        )));
        $trusted = array_values(array_unique(array_map(
            static fn($v): string => strtoupper(trim((string) $v)), $roles
        )));
        if ($actor === '' || $allowed === [] || array_intersect($allowed,$trusted) === []) {
            throw new \RuntimeException('UC116_SECRETARY_ROLE_DENIED', 403);
        }
        foreach ($trusted as $role) {
            if (!preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role)) {
                throw new \RuntimeException('UC116_SECRETARY_ROLE_INVALID', 403);
            }
        }
        if (!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor)) {
            throw new \RuntimeException('UC116_SECRETARY_ACTOR_INVALID', 401);
        }
        return [$actor, $trusted];
    }

    public static function csrf(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new \RuntimeException('UC116_SECRETARY_SESSION_REQUIRED', 401);
        }
        $token = $_SESSION['csrf_uc116'] ?? null;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['csrf_uc116'] = $token;
        }
        return $token;
    }

    public static function assertCsrf(mixed $submitted): void
    {
        $expected = $_SESSION['csrf_uc116'] ?? null;
        if (!is_string($expected) || !is_string($submitted)
            || !preg_match('/^[a-f0-9]{64}$/D', $expected)
            || !hash_equals($expected, $submitted)) {
            throw new \RuntimeException('UC116_SECRETARY_CSRF_REJECTED', 403);
        }
    }

    public static function id(mixed $id): int
    {
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,10}$/D', $id)
            || (int)$id <= 0) {
            throw new \RuntimeException('UC116_INVALID_ENROLLMENT', 422);
        }
        return (int) $id;
    }

    public static function assertSameOrigin(): void
    {
        if (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
            throw new \RuntimeException('UC116_AJAX_REQUIRED', 403);
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $expected = trim((string) (getenv('SIF_UC116_INTRANET_ORIGIN') ?: ''));
        // No production-domain fallback in DEV/PRE; the host binding is configured per deployment.
        if (!in_array($expected, ['https://intranet-dev.prisma.cat',
            'https://intranet-pre.prisma.cat'], true)
            || !hash_equals($expected, 'https://' . $host)
            || ($origin !== '' && !hash_equals($expected, strtolower($origin)))) {
            throw new \RuntimeException('UC116_SAME_ORIGIN_REQUIRED', 403);
        }
    }
}