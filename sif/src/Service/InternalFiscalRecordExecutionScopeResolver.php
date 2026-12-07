<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Execute a previously approved UC-074 fiscal record only when the executing
 * actor has a separate server-configured role. Approver != executor scope.
 */
final class InternalFiscalRecordExecutionScopeResolver
{
    private array $roles = [];

    public function __construct(array $configuredRoles)
    {
        foreach ($configuredRoles as $role) {
            if (!is_string($role)) {
                throw SifException::validation('Invalid UC-074 record execution role');
            }
            $role = strtoupper(trim($role));
            if ($role === '' || strlen($role) > 80) {
                throw SifException::validation('Invalid UC-074 record execution role');
            }
            $this->roles[$role] = true;
        }
        if ($this->roles === []) {
            throw SifException::unavailable('UC-074 record execution roles are not configured');
        }
    }

    public function resolve(array $actor): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $requestId = trim((string) ($actor['request_id'] ?? ''));
        if ($actorId === '' || strlen($actorId) > 120 || $requestId === ''
            || strlen($requestId) > 120 || !is_array($actor['roles'] ?? null)
        ) {
            throw SifException::forbidden('UC-074 fiscal record execution requires an authenticated actor');
        }
        foreach ($actor['roles'] as $role) {
            $normalized = strtoupper(trim((string) $role));
            if (isset($this->roles[$normalized])) {
                $actor['actor_id'] = $actorId;
                $actor['request_id'] = $requestId;
                $actor['fiscal_record_execution_scope'] = true;
                $actor['fiscal_record_execution_role'] = $normalized;
                return $actor;
            }
        }
        throw SifException::forbidden('UC-074 fiscal record execution role is not authorized');
    }
}
