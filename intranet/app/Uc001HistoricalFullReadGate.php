<?php

declare(strict_types=1);

/**
 * Local preflight for UC-001 historical FULL reading. The SIF separately
 * authenticates the signed internal request and applies the canonical scope.
 * Never include the PAY/SIF source tree from the INTRANET document root.
 */
final class Uc001HistoricalFullReadGate
{
    public static function assertAllowed(string $actorId, array $actorRoles): void
    {
        if (trim($actorId) === '') {
            throw new RuntimeException('Historical invoice actor unavailable', 401);
        }

        $full = self::configuredRoles('SIF_INVOICE_FULL_READ_ROLES');
        $minimal = self::configuredRoles('SIF_INVOICE_MINIMAL_READ_ROLES');
        if ($full === [] || array_intersect($full, $minimal) !== []) {
            throw new RuntimeException('Historical invoice read role policy unavailable', 503);
        }

        $roles = self::normalize($actorRoles);
        if (array_intersect($roles, $full) === []) {
            throw new RuntimeException('Full historical invoice read permission required', 403);
        }
    }

    private static function configuredRoles(string $variable): array
    {
        $raw = getenv($variable);
        if ($raw === false && $variable === 'SIF_INVOICE_MINIMAL_READ_ROLES') {
            return [];
        }
        if (!is_string($raw) || strlen($raw) > 8192) {
            throw new RuntimeException('Historical invoice read role policy unavailable', 503);
        }
        $roles = self::normalize(explode(',', $raw));
        foreach ($roles as $role) {
            if (strlen($role) > 80) {
                throw new RuntimeException('Historical invoice read role policy unavailable', 503);
            }
        }
        return $roles;
    }

    private static function normalize(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role) || strlen($role) > 8192) {
                throw new RuntimeException('Historical invoice role invalid', 503);
            }
            $value = strtoupper(trim($role));
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }
        return array_keys($normalized);
    }
}
