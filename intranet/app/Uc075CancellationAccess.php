<?php

declare(strict_types=1);

/** Invoice READ and EDIT remain distinct from the explicit fiscal role lists. */
final class Uc075CancellationAccess
{
    public static function resolve(object $user, object $intranet, array $config): array
    {
        Uc075CancellationConfig::assertReady($config);
        if (method_exists($intranet, 'consultaRolsUsuari') && method_exists($user, 'replaceRols')) {
            $user->replaceRols((string) $intranet->consultaRolsUsuari());
        }
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/');
        LegacyInvoiceMutationAuthorization::assertCanEdit($user, $intranet, '/alumnes/factura/');
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles = array_values(array_unique(array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)), $roles
        )));
        $approve = array_intersect($roles, $config['approval_roles']) !== [];
        $execute = array_intersect($roles, $config['execution_roles']) !== [];
        if (!$approve && !$execute) {
            throw new RuntimeException('No tens un rol autoritzat per a l’anul·lació fiscal', 403);
        }
        return ['actor_id' => $actorId, 'roles' => $roles,
            'can_approve' => $approve, 'can_execute' => $execute];
    }
}
