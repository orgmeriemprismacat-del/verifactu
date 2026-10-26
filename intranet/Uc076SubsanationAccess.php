<?php
declare(strict_types=1);

final class Uc076SubsanationAccess
{
    public static function resolve(object $user, object $intranet, array $config): array
    {
        Uc076SubsanationConfig::assertReady($config);
        if (!method_exists($intranet, 'consultaRolsEdiicio')) {
            throw new RuntimeException('No es poden consultar els permisos de factura', 503);
        }
        // LegacyInvoiceReadContext::open has just authenticated this user and
        // refreshed its roles from usuaris. The serialized Intranet object can
        // describe an older profile; never replace the validated actor's roles
        // with consultaRolsUsuari() from that unrelated object.
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/');
        LegacyInvoiceMutationAuthorization::assertCanEdit($user, $intranet, '/alumnes/factura/');
        [$id, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles = array_values(array_unique(array_map(static fn ($role): string => strtoupper(trim((string) $role)), $roles)));
        $approve = array_intersect($roles, $config['approval_roles']) !== [];
        $execute = array_intersect($roles, $config['execution_roles']) !== [];
        if (!$approve && !$execute) throw new RuntimeException('No tens permís de subsanació fiscal', 403);
        return ['actor_id' => $id, 'roles' => $roles, 'can_approve' => $approve, 'can_execute' => $execute];
    }
}
