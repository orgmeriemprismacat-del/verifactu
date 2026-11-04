<?php
declare(strict_types=1);

/**
 * Legacy intranet stores numeric role IDs in users.ROLS and apartats ACLs.
 * SUPERADMIN is a row in rols (not a magic string in users.ROLS).
 * The privileged account restriction is independent of membership.
 */
final class IntranetAccessManagerPolicy
{
    public const ROLE = 'SUPERADMIN';
    private const OWNERS = ['77922662l', 'meriem_developer'];

    public static function isOwner(string $actor): bool
    {
        return in_array(strtolower(trim($actor)), self::OWNERS, true);
    }

    public static function allowed(string $actor, array $roles, int $superadminRoleId): bool
    {
        if (!self::isOwner($actor) || $superadminRoleId < 1) {
            return false;
        }
        $expected = (string) $superadminRoleId;
        foreach ($roles as $role) {
            if ((is_string($role) || is_int($role))
                && trim((string)$role) === $expected) {
                return true;
            }
        }
        return false;
    }

    public static function protectedAccount(string $username): bool
    {
        return self::isOwner($username);
    }

    /**
     * Explicit, environment-controlled names. ADMIN (ordinary functional
     * administrator) can be granted if expressly allowlisted, never SUPERADMIN.
     */
    public static function availableRoleNames(): array
    {
        $raw = (string) (getenv('INTRANET_ACCESS_MANAGER_ALLOWED_ROLES') ?: '');
        if ($raw === '') {
            return [];
        }
        $names = [];
        foreach (explode(',', $raw) as $item) {
            $name = strtoupper(trim($item));
            if (preg_match('/^[A-Z0-9_-]{1,20}$/D', $name) !== 1
                || $name === self::ROLE) {
                continue;
            }
            $names[] = $name;
        }
        return array_values(array_unique($names));
    }

    /**
     * Update one numeric role in a legacy pipe-delimited ACL. Other IDs stay
     * untouched and SUPERADMIN is never passed as the editable role.
     */
    public static function setAclRole(string $acl, string $roleId, bool $enabled): string
    {
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $roleId) !== 1) {
            throw new InvalidArgumentException('Identificador invàlid');
        }
        $tokens = $acl === '' ? [] : explode('|', $acl);
        foreach ($tokens as $token) {
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $token) !== 1) {
                throw new InvalidArgumentException('ACL legacy invàlida');
            }
        }
        $tokens = array_values(array_filter($tokens,
            static fn (string $token): bool => $token !== $roleId));
        if ($enabled) {
            $tokens[] = $roleId;
        }
        $result = implode('|', $tokens);
        if (strlen($result) > 255) {
            throw new InvalidArgumentException('Llista de rols massa llarga');
        }
        return $result;
    }

    /** Strict numeric role IDs, checked against those resolved from rols. */
    public static function checkedRoles(array $requested, array $allowedIds): array
    {
        if (count($requested) > 40) {
            throw new InvalidArgumentException('Massa rols');
        }
        $roles = [];
        foreach ($requested as $role) {
            if (!is_string($role) || preg_match('/^[1-9][0-9]{0,9}$/D', $role) !== 1
                || !in_array($role, $allowedIds, true)) {
                throw new InvalidArgumentException('Rol no autoritzat');
            }
            $roles[] = $role;
        }
        return array_values(array_unique($roles));
    }
}
