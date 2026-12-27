<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class InternalInvoiceBeforePaymentScopeResolver
{
    private array $writeRoles;

    public function __construct(array $writeRoles)
    {
        $this->writeRoles = $this->normalizeRoles($writeRoles);

        if ($this->writeRoles === []) {
            throw SifException::unavailable('UC004 write roles not configured: SIF_INVOICE_BEFORE_PAYMENT_WRITE_ROLES');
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
        $authorizedWriteRoles = array_values(array_intersect($roles, $this->writeRoles));
        if ($authorizedWriteRoles === []) {
            throw SifException::forbidden('Invoice-before-payment write role is not authorized');
        }

        $resolved = $authenticatedActor;
        $resolved['actor_id'] = $actorId;
        $resolved['roles'] = $roles;
        // Auditing the first arbitrary user role could misstate the permission.
        $resolved['invoice_before_payment_write_role'] = $authorizedWriteRoles[0];
        $resolved['invoice_before_payment_scope'] = [
            'issue' => true,
            'preview' => true,
        ];
        $resolved['invoice_before_payment_scope_source'] = 'INTERNAL_ROLE';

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
