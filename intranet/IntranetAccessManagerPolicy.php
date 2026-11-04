<?php
declare(strict_types=1);

/**
 * Dedicated capability, distinct from ADMIN. Both actor identity and
 * the freshly reloaded database role are required (never session role alone).
 */
final class IntranetAccessManagerPolicy
{
    public const ROLE = 'SUPERADMIN_INFORMATIC';
    private const OWNERS = ['77922662l', 'meriem_developer'];

    public static function allowed(string $actor, array $roles): bool
    {
        $actor = strtolower(trim($actor));
        $allowed = false;
        foreach (self::OWNERS as $owner) {
            $allowed = $allowed || hash_equals($owner, $actor);
        }
        return $allowed && in_array(self::ROLE, array_map(
            static fn ($role) => strtoupper(trim((string) $role)), $roles
        ), true);
    }

    public static function protectedAccount(string $username): bool
    {
        return in_array(strtolower(trim($username)), self::OWNERS, true);
    }

    public static function availableRoleNames(): array
    {
        $raw = (string) (getenv('INTRANET_ACCESS_MANAGER_ALLOWED_ROLES') ?: '');
        if ($raw === '') {
            return [];
        }
        $roles = array_values(array_unique(array_filter(array_map(
            static fn (string $name): string => strtoupper(trim($name)),
            explode(',', $raw)
        ), static fn (string $name): bool =>
            preg_match('/^[A-Z0-9_\-]{2,40}$/D', $name) === 1
            && $name !== self::ROLE
            && !preg_match('/ADMIN|ROOT|SUPERUSER|GESTOR|OWNER|SYSTEM/', $name)
        )));
        return $roles;
    }

    public static function checkedRoles(array $requested, array $allowed): array
    {
        if (count($requested) > 40) {
            throw new InvalidArgumentException('Massa rols');
        }
        $roles = [];
        foreach ($requested as $role) {
            if (!is_string($role) || !in_array($role, $allowed, true)) {
                throw new InvalidArgumentException('Rol no autoritzat');
            }
            $roles[] = $role;
        }
        return array_values(array_unique($roles));
    }
}
