<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Consumes the canonical INTERNAL_ROLE policy, never a PDF or temporary auditor grant. */
final class FiscalAuditScope
{
    public function resolve(array $context, array $config): array
    {
        // A separate explicit list declares which existing read roles are INTERNAL.
        // An external/temporary role is not upgraded by SIF_AEAT_READ_ROLES alone.
        $roles = $config['uc035']['internal_read_roles'] ?? null;
        if ($roles === null) $roles = explode(',', (string) (getenv('SIF_UC035_INTERNAL_READ_ROLES') ?: ''));
        if (!is_array($roles)) throw SifException::forbidden('Fiscal audit internal scope is not configured');
        $roles = array_values(array_filter($roles, static fn ($role): bool => is_string($role)
            && strlen($role) <= 80 && !preg_match('/[\x00-\x1f\x7f]/', $role)));
        $roles = array_map(static fn (string $role): string => strtoupper(trim($role)), $roles);
        $readRoles = array_map(static fn ($role): string => is_string($role) ? strtoupper(trim($role)) : '',
            (array) ($config['aeat']['read_roles'] ?? []));
        $roles = array_values(array_intersect($roles, $readRoles));
        $resolved = (new InternalInvoiceScopeResolver($roles))->resolve($context);
        if (($resolved['invoice_scope_source'] ?? null) !== 'INTERNAL_ROLE'
            || ($resolved['invoice_scope']['all'] ?? null) !== true
            || ($resolved['invoice_scope']['projection'] ?? null) !== 'FULL') {
            throw SifException::forbidden('Fiscal audit scope is unavailable');
        }
        return ['kind' => 'INTERNAL', 'source' => 'INTERNAL_ROLE',
            'role' => $resolved['invoice_scope_role'], 'projection' => 'UC035_REDACTED',
            'all_invoices' => true];
    }

    public function restrictFilters(array $filters, array $scope): array
    {
        $this->assertInternal($scope);
        return $filters;
    }

    public function assertRecord(array $row, array $scope): void
    {
        $this->assertInternal($scope);
    }

    private function assertInternal(array $scope): void
    {
        if (($scope['kind'] ?? null) !== 'INTERNAL' || ($scope['all_invoices'] ?? null) !== true) {
            // UC059 has no canonical live grant resolver at the audited SHA. Fail closed;
            // never reinterpret UC080's document-only grants as fiscal-record access.
            throw SifException::forbidden('Fiscal record scope is not authorized');
        }
    }
}
