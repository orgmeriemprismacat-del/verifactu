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

    /**
     * The DEV rectification-only workflow may reuse the operator's current
     * UC005 write authorization when no separate UC074 list was provisioned.
     * An explicit UC074 list remains authoritative (including denial).
     * Never use this for general fiscal classification or other executors.
     * The caller still owns authentication, confirmation and action gates.
     */
    public static function resolveForRectification(array $config, array $authenticatedActor): array
    {
        $classification = (array) ($config['fiscal_correction'] ?? []);
        $roles = (array) ($classification['write_roles'] ?? []);
        if (($classification['enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 fiscal classification is disabled');
        }
        if ($roles !== [] || ($config['env'] ?? null) !== 'development') {
            return (new self($roles))->resolve($authenticatedActor);
        }

        $rectification = (array) ($config['rectification'] ?? []);
        if (($rectification['enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-005 rectification is disabled');
        }

        // Resolve against PAY's configured UC005 roles, never payload scopes,
        // an old invoice, the mere existence of a PDF, or a guessed role.
        $verified = (new InternalRectificationScopeResolver(
            (array) ($rectification['write_roles'] ?? [])
        ))->resolve($authenticatedActor);
        // Keep the canonical UC074 result/audit contract and only the matched
        // real UC005 role. Do not copy the rectification executor scope.
        return (new self([(string) $verified['rectification_role']]))->resolve($authenticatedActor);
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
