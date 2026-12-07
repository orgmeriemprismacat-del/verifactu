<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Internal role policy or an explicitly presented, live UC045/059 grant. */
final class FiscalAuditScope
{
    public function resolve(array $context, array $config, ?\PDO $db = null): array
    {
        // Presence is intentional: an invalid/expired explicit grant cannot fall
        // back to a broader internal role held by the same authenticated actor.
        if (array_key_exists('fiscal_audit_access', $context)) {
            if ($db === null) throw SifException::unavailable('Fiscal auditor grant transaction is unavailable');
            $authority = new FiscalAuditGrantService();
            $access = $authority->normalizeAccess($context['fiscal_audit_access']);
            $roles = $config['uc035']['auditor_read_roles'] ?? null;
            if ($roles === null) $roles = explode(',', (string) (getenv('SIF_UC035_AUDITOR_READ_ROLES') ?: ''));
            $allowed = array_values(array_intersect($this->roles($context['roles'] ?? []), $this->roles($roles)));
            if ($allowed === []) throw SifException::forbidden('Temporary fiscal auditor role is not authorized');
            $grant = $authority->authorize($db, $context, $access, $config);
            $scope = ['kind' => 'AUDITOR_GRANT', 'source' => 'UC045_059',
                'role' => $allowed[0], 'projection' => 'UC035_REDACTED', 'all_invoices' => false,
                'grant_id' => $grant['grant_id'], 'grant_version' => $grant['version'],
                'invoice_uuids' => $grant['invoice_uuids'], 'can_export' => $grant['can_export'],
                'valid_from' => $grant['valid_from'], 'valid_until' => $grant['valid_until'],
                'granted_by' => $grant['granted_by']];
            $this->invoiceUuids($scope);
            return $scope;
        }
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
        $invoices = $this->invoiceUuids($scope);
        if ($invoices !== null && isset($filters['uuid_factura'])
            && !in_array($filters['uuid_factura'], $invoices, true)) {
            throw SifException::forbidden('Fiscal invoice is outside the authorized scope');
        }
        return $filters;
    }

    public function assertRecord(array $row, array $scope): void
    {
        $invoices = $this->invoiceUuids($scope);
        if ($invoices !== null && !in_array($row['UUID_FACTURA'] ?? null, $invoices, true)) {
            throw SifException::forbidden('Fiscal record is outside the authorized scope');
        }
    }

    /** null means the existing explicit global internal policy; [] never means all. */
    public function invoiceUuids(array $scope): ?array
    {
        if (($scope['kind'] ?? null) === 'INTERNAL' && ($scope['all_invoices'] ?? null) === true) return null;
        $invoices = $scope['invoice_uuids'] ?? null;
        if (($scope['kind'] ?? null) !== 'AUDITOR_GRANT' || ($scope['all_invoices'] ?? null) !== false
            || !is_array($invoices) || !array_is_list($invoices) || count($invoices) < 1 || count($invoices) > 100) {
            throw SifException::forbidden('Fiscal record scope is not authorized');
        }
        foreach ($invoices as $uuid) {
            if (!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid)) {
                throw SifException::forbidden('Fiscal invoice scope is invalid');
            }
        }
        if (count(array_unique($invoices)) !== count($invoices)) throw SifException::forbidden('Fiscal invoice scope is ambiguous');
        return $invoices;
    }

    public function assertExport(array $scope): void
    {
        if ($this->invoiceUuids($scope) !== null && ($scope['can_export'] ?? null) !== true) {
            throw SifException::forbidden('Fiscal evidence export is not granted');
        }
    }

    public function redactChain(array $chain, array $scope): array
    {
        if ($this->invoiceUuids($scope) !== null) {
            // Predecessors are used only for internal verification. The global
            // head is another resource and is not exposed by a partial grant.
            $chain['head'] = null;
            $chain['scope'] = 'AUTHORIZED_INVOICE_AND_GLOBAL_LINKS';
            $chain['full_chain_verified'] = false;
            // The partial result describes the selected records and their links,
            // not an unrelated global head. Preserve all local integrity issues.
            $chain['issues'] = array_values(array_filter($chain['issues'],
                static fn (string $issue): bool => !str_starts_with($issue, 'CHAIN_HEAD_')));
            $chain['status'] = $chain['issues'] === []
                ? ($chain['status'] === 'NOT_APPLICABLE' ? 'NOT_APPLICABLE' : 'PASS') : 'FAIL';
        }
        return $chain;
    }

    private function roles(mixed $roles): array
    {
        if (!is_array($roles)) return [];
        $result = [];
        foreach ($roles as $role) {
            if (!is_string($role) || strlen($role) > 80 || preg_match('/[\x00-\x1f\x7f]/', $role)) continue;
            $role = strtoupper(trim($role));
            if ($role !== '') $result[$role] = true;
        }
        return array_keys($result);
    }
}
