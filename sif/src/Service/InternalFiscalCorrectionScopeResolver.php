<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class InternalFiscalCorrectionScopeResolver
{
    private array $writeRoles;

    public function __construct(array $writeRoles)
    {
        $this->writeRoles = $this->normalizeRoles($writeRoles);

        if ($this->writeRoles === []) {
            throw new \RuntimeException(
                'Fiscal correction classification write roles are not configured'
            );
        }
        foreach ($this->writeRoles as $role) {
            if (mb_strlen($role, 'UTF-8') > 80) {
                throw new \RuntimeException(
                    'Fiscal correction classification role exceeds audit storage limit'
                );
            }
        }
    }

    public function resolve(array $authenticatedActor): array
    {
        $actorId = trim((string) ($authenticatedActor['actor_id'] ?? ''));
        if ($actorId === '') {
            throw SifException::forbidden('Authenticated actor is required');
        }

        $roles = $authenticatedActor['roles'] ?? [];
        if (!is_array($roles)) {
            throw SifException::forbidden('Authenticated actor roles are required');
        }

        $roles = $this->normalizeRoles($roles);
        $matched = array_values(array_intersect($roles, $this->writeRoles));
        if ($matched === []) {
            throw SifException::forbidden(
                'Fiscal correction classification role is not authorized'
            );
        }

        $resolved = $authenticatedActor;
        $resolved['actor_id'] = $actorId;
        $resolved['roles'] = $roles;
        $resolved['fiscal_correction_scope'] = [
            'approve_rectification' => true,
        ];
        $resolved['fiscal_correction_scope_source'] = 'INTERNAL_ROLE';
        $resolved['fiscal_correction_role'] = $matched[0];

        return $resolved;
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }

        return array_keys($normalized);
    }
}
