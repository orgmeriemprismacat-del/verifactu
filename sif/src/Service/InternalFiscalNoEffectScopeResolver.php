<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A separate, explicitly configured UC-074 scope; never implied by UC-005. */
final class InternalFiscalNoEffectScopeResolver
{
    private array $allowed;

    public function __construct(array $roles)
    {
        $this->allowed = [];
        foreach ($roles as $role) {
            $normalized = strtoupper(trim((string) $role));
            if ($normalized !== '' && mb_strlen($normalized, 'UTF-8') <= 80) {
                $this->allowed[$normalized] = true;
            }
        }
        if ($this->allowed === []) {
            throw new \RuntimeException('UC-074 no-effect approval roles are not configured');
        }
    }

    public function resolve(array $actor): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $requestId = trim((string) ($actor['request_id'] ?? ''));
        if ($actorId === '' || mb_strlen($actorId, 'UTF-8') > 120
            || $requestId === '' || mb_strlen($requestId, 'UTF-8') > 120
            || !is_array($actor['roles'] ?? null)
        ) {
            throw SifException::forbidden('UC-074 no-effect approval requires an authenticated actor');
        }
        foreach ($actor['roles'] as $role) {
            $normalized = strtoupper(trim((string) $role));
            if (isset($this->allowed[$normalized])) {
                $actor['actor_id'] = $actorId;
                $actor['request_id'] = $requestId;
                $actor['fiscal_correction_role'] = $normalized;
                $actor['fiscal_correction_scope'] = ['approve_no_fiscal_effect' => true];
                return $actor;
            }
        }
        throw SifException::forbidden('UC-074 no-effect approval role is not authorized');
    }
}
