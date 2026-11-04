<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifFiscalAuditRuntimeGate.php';
require_once dirname(__DIR__) . '/LegacyInvoiceReadContext.php';
require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';

/** UC035-specific policy over the unchanged canonical Intranet identity/menu guard. */
final class SifFiscalAuditAccess
{
    public const PAGE = '/sif-registres-aeat.php';

    public static function open(bool $manage = false): array
    {
        SifFiscalAuditRuntimeGate::assertEnabled();
        if ($manage) SifFiscalAuditRuntimeGate::assertGrantsEnabled();
        [$user, $intranet] = LegacyInvoiceReadContext::open(self::PAGE);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles = self::roles($roles);
        $internal = array_values(array_intersect($roles, self::configured('SIF_AEAT_READ_ROLES'),
            self::configured('SIF_UC035_INTERNAL_READ_ROLES')));
        $auditor = SifFiscalAuditRuntimeGate::grantsEnabled()
            && array_intersect($roles, self::configured('SIF_UC035_AUDITOR_READ_ROLES')) !== [];
        $manager = SifFiscalAuditRuntimeGate::grantsEnabled()
            && array_intersect($internal, self::configured('SIF_UC035_GRANT_MANAGE_ROLES')) !== [];
        if (($manage && !$manager) || (!$manage && $internal === [] && !$auditor)) {
            throw new RuntimeException('Fiscal audit access denied', 403);
        }
        return ['actor_id' => $actor, 'roles' => $roles, 'user' => $user, 'intranet' => $intranet,
            'can_internal' => $internal !== [], 'can_auditor' => $auditor, 'can_manage' => $manager];
    }

    public static function configured(string $name): array
    {
        return self::roles(explode(',', (string) (getenv($name) ?: '')));
    }

    public static function roles(array $roles): array
    {
        $result = [];
        foreach ($roles as $role) {
            if (!is_string($role) || strlen($role) > 80 || preg_match('//u', $role) !== 1
                || preg_match('/\p{Cc}/u', $role)) continue;
            $role = strtoupper(trim($role));
            if ($role !== '') $result[$role] = true;
        }
        return array_keys($result);
    }

    public static function persist(array $context): void
    {
        LegacyInvoiceReadContext::persist($context['user'], $context['intranet']);
    }
}
