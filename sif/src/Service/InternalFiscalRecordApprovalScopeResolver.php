<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** UC-074 role is independent from both UC-005 execution and AEAT sending. */
final class InternalFiscalRecordApprovalScopeResolver
{
    private array $allowlist = [];

    public function __construct(array $roles)
    {
        foreach ($roles as $role) {
            if (!is_string($role)) {
                throw SifException::validation('Invalid UC-074 record role configuration');
            }
            $code = strtoupper(trim($role));
            if ($code !== '' && strlen($code) <= 80) {
                $this->allowlist[$code] = true;
            }
        }
        if ($this->allowlist === []) {
            throw new \RuntimeException('UC-074 fiscal record classification roles are not configured');
        }
    }

    public function resolve(array $actor): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $requestId = trim((string) ($actor['request_id'] ?? ''));
        $roles = $actor['roles'] ?? null;
        if ($actorId === '' || strlen($actorId) > 120
            || $requestId === '' || strlen($requestId) > 120
            || !is_array($roles)
        ) {
            throw SifException::forbidden('UC-074 record classification requires authenticated actor');
        }
        foreach ($roles as $role) {
            $normalized = strtoupper(trim((string) $role));
            if (isset($this->allowlist[$normalized])) {
                $actor['actor_id'] = $actorId;
                $actor['request_id'] = $requestId;
                $actor['fiscal_correction_role'] = $normalized;
                $actor['fiscal_correction_scope'] = ['approve_record_correction' => true];
                return $actor;
            }
        }
        throw SifException::forbidden('UC-074 fiscal record classification role is not authorized');
    }
}
