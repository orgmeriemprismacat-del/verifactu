<?php

declare(strict_types=1);

foreach (['LegacyInvoiceReadContext.php', 'SifAuthenticatedActor.php'] as $dependency) {
    $path = dirname(__DIR__) . '/' . $dependency;
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('AEAT access dependency unavailable', 503);
    }
    require_once $path;
}

/** Shared prepared page/bridge access; never a replacement session bootstrap. */
final class SifAeatAccess
{
    public const PAGE = '/sif-registres-aeat.php';

    public static function open(): array
    {
        // Refresh credentials/roles and check the unique canonical menu policy
        // through the shared channel. Do not deserialize the session again.
        [$user, $intranet] = LegacyInvoiceReadContext::open(self::PAGE);
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles = array_values(array_unique(array_filter(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)),
            $roles
        ))));
        $readRoles = array_values(array_filter(array_map(
            static fn (string $role): string => strtoupper(trim($role)),
            explode(',', getenv('SIF_AEAT_READ_ROLES') ?: '')
        )));
        if ($readRoles === [] || array_intersect($roles, $readRoles) === []) {
            throw new RuntimeException('AEAT read access denied', 403);
        }

        return [
            'actor_id' => $actorId,
            'roles' => $roles,
            'user' => $user,
            'intranet' => $intranet,
        ];
    }

    public static function persist(array $context): void
    {
        LegacyInvoiceReadContext::persist($context['user'], $context['intranet']);
    }
}
