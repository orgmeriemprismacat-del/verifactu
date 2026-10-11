<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class DashboardAuthorizationPolicy
{
    /** A missing role allowlist always denies access. */
    public function assertAllowed(array $actor, array $allowedRoles): void
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        if ($actorId === '' || strlen($actorId) > 120) {
            throw SifException::unauthorized('Invalid dashboard actor');
        }
        $allowed = $this->roles($allowedRoles);
        $actual = $this->roles((array) ($actor['roles'] ?? []));
        if ($allowed === [] || array_intersect($allowed, $actual) === []) {
            throw SifException::forbidden('Dashboard role is not authorized');
        }
    }

    public function roles(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }
            $role = strtoupper(trim($value));
            if ($role !== '' && strlen($role) <= 80 && preg_match('/^[A-Z0-9_:-]+$/D', $role)) {
                $result[$role] = true;
            }
        }
        return array_slice(array_keys($result), 0, 32);
    }
}
