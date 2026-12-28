<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class InternalStudentEconomicScopeResolver
{
    public function __construct(
        private array $fullReadRoles,
        private array $minimalReadRoles = []
    ) {
        $this->fullReadRoles = $this->normalizeRoles($this->fullReadRoles);
        $this->minimalReadRoles = $this->normalizeRoles($this->minimalReadRoles);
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
        [$projection, $scopeRole] = $this->projectionFor($roles);
        if ($projection === null || $scopeRole === null) {
            throw SifException::forbidden('Student economic read role is not authorized');
        }

        $resolved = $authenticatedActor;
        $resolved['actor_id'] = $actorId;
        $resolved['roles'] = $roles;
        $resolved['student_economic_scope'] = [
            'all' => true,
            'projection' => $projection,
        ];
        $resolved['student_economic_scope_source'] = 'INTERNAL_ROLE';
        $resolved['student_economic_scope_role'] = $scopeRole;

        // Reuse the existing, server-side authorization contracts instead of
        // bypassing them inside the aggregate read model.
        $resolved['student_scope'] = [
            'all' => true,
            'write' => false,
        ];
        $resolved['invoice_scope'] = [
            'all' => true,
            'projection' => $projection,
        ];
        $resolved['invoice_scope_source'] = 'STUDENT_ECONOMIC_READ';
        $resolved['invoice_scope_role'] = $scopeRole;

        return $resolved;
    }

    /** A filter by payment method reveals economic information even if it returns IDs only. */
    public function resolveFull(array $authenticatedActor): array
    {
        $resolved = $this->resolve($authenticatedActor);
        if (($resolved['student_economic_scope']['projection'] ?? null) !== 'FULL') {
            throw SifException::forbidden('Full student economic read scope required');
        }
        return $resolved;
    }

    private function projectionFor(array $roles): array
    {
        foreach ($roles as $role) {
            if (in_array($role, $this->fullReadRoles, true)) {
                return ['FULL', $role];
            }
        }

        foreach ($roles as $role) {
            if (in_array($role, $this->minimalReadRoles, true)) {
                return ['MINIMAL', $role];
            }
        }

        return [null, null];
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role) && !is_int($role)) continue;
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                // Role IDs in legacy INTRANET are numeric strings. PHP casts
                // numeric array keys to int; the SIF audit actor_role requires
                // a string. Preserve the actual role, not an invented alias.
                $normalized[$value] = $value;
            }
        }

        return array_values($normalized);
    }
}
