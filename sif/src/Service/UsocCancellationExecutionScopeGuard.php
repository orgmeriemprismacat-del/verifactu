<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-013 financial permission boundary for the signed internal USOC API.
 *
 * USOC.manage permits planning and case management; executing a cancellation
 * and registering an economic REFUND both require separately configured roles
 * and independent off-by-default feature gates.
 */
final class UsocCancellationExecutionScopeGuard
{
    public function assertAllowed(array $actor, array $config, array $request): void
    {
        if (($config['cancellation_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-013 cancellation execution is disabled');
        }
        $this->assertRole(
            $actor,
            (array) ($config['cancellation_write_roles'] ?? []),
            'cancellation execution'
        );

        $wantsRefund = false;
        foreach (['student', 'entity'] as $role) {
            $decision = $request[$role] ?? null;
            if (!is_array($decision)) {
                throw SifException::validation(
                    'UC-013 cancellation requires a payer decision for ' . $role
                );
            }
            $rawAction = $decision['economic_action'] ?? null;
            if (!is_string($rawAction)) {
                throw SifException::validation(
                    'UC-013 economic action must be a string for ' . $role
                );
            }
            $action = strtoupper(trim($rawAction));
            if (!in_array($action, ['REFUND', 'NO_REFUND', 'DEFER_REFUND'], true)) {
                throw SifException::validation(
                    'UC-013 economic action is not supported for ' . $role
                );
            }
            if ($action === 'REFUND') {
                $wantsRefund = true;
            }
        }

        if (!$wantsRefund) {
            return;
        }
        if (($config['refund_registration_enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-013 refund registration is disabled');
        }
        $this->assertRole(
            $actor,
            (array) ($config['refund_write_roles'] ?? []),
            'refund registration'
        );
    }

    private function assertRole(array $actor, array $allowed, string $scope): void
    {
        $actorRoles = $this->normalizeRoles($actor['roles'] ?? []);
        $writeRoles = $this->normalizeRoles($allowed);
        if (trim((string) ($actor['actor_id'] ?? '')) === ''
            || $writeRoles === []
            || array_intersect($actorRoles, $writeRoles) === []
        ) {
            throw SifException::forbidden(
                'UC-013 ' . $scope . ' role is not authorized'
            );
        }
    }

    private function normalizeRoles(mixed $roles): array
    {
        if (!is_array($roles)) {
            return [];
        }
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role)) {
                continue;
            }
            $name = strtoupper(trim($role));
            if ($name !== '') {
                $normalized[$name] = true;
            }
        }
        return array_keys($normalized);
    }
}
