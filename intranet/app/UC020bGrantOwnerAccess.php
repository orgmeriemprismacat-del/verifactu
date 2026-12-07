<?php

declare(strict_types=1);

/**
 * One DEV-only authority for opening the owner's case-grant screen and
 * processing its POST. A menu link does not itself grant any per-case access.
 */
final class UC020bGrantOwnerAccess
{
    public static function assertEnabled(): void
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC020B_SECRETARIA_DEV_ENABLED') !== '1'
            || getenv('SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED') !== '1'
            || getenv('SIF_UC116_GRANT_ADMIN_ENABLED') !== '1') {
            throw new RuntimeException('UC020b grant owner route unavailable.', 503);
        }
    }

    /** @return array{0:string,1:list<string>} */
    public static function actor(bool $sessionVerified): array
    {
        self::assertEnabled();
        if (!$sessionVerified || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('UC020b owner session is not verified.', 401);
        }
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user = @unserialize($_SESSION['usuari'], [
            'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64,
        ]);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles = array_values(array_unique(array_map(
            static fn(mixed $role): string => strtoupper(trim((string) $role)),
            $roles
        )));
        $owner = (string) (getenv('SIF_UC116_GRANT_ADMIN_ACTOR') ?: '');
        $role = (string) (getenv('SIF_UC020B_GRANT_ADMIN_ROLE') ?: '');
        if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $owner) !== 1
            || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1
            || !hash_equals($owner, $actor)
            || !in_array($role, $roles, true)) {
            throw new RuntimeException('UC020b owner has no current permission.', 403);
        }
        return [$actor, $roles];
    }
}
