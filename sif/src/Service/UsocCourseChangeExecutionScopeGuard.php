<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

final class UsocCourseChangeExecutionScopeGuard
{
    public function assertAllowed(array $actor, array $config): void
    {
        if (($config['course_change_execution_enabled'] ?? false) !== true) throw SifException::forbidden('USOC course change execution is disabled');
        $normalize = static fn(array $roles): array => array_values(array_filter(array_map(
            static fn($role): string => is_string($role) ? strtoupper(trim($role)) : '',$roles)));
        $roles = $normalize((array)($actor['roles'] ?? []));
        $allowed = $normalize((array)($config['course_change_write_roles'] ?? []));
        if (trim((string)($actor['actor_id'] ?? '')) === '' || $allowed === [] || array_intersect($roles,$allowed) === []) {
            throw SifException::forbidden('USOC course change write role is not authorized');
        }
    }
}
