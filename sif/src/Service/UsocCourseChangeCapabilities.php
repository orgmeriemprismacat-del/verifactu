<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Read-only UI capabilities; never replaces per-invoice UC074 approval validation. */
final class UsocCourseChangeCapabilities
{
    public static function forActor(array $actor,array $config,array $execution): array
    {
        $ready=($execution['state'] ?? '')==='REQUESTED' && ($execution['phase'] ?? '')==='LEGACY_COMPLETED';
        $allowed=false;
        if ($ready && ($config['rectification']['enabled'] ?? false)===true
            && trim((string)($config['fiscal_correction']['policy_version'] ?? ''))!==''
            && in_array($config['usoc']['aeat_exemption_reason'] ?? null,['E1','E2','E3','E4','E5','E6','E7','E8'],true)) {
            try {
                (new UsocCourseChangeExecutionScopeGuard())->assertAllowed($actor,(array)($config['usoc'] ?? []));
                (new InternalRectificationScopeResolver((array)($config['rectification']['write_roles'] ?? [])))->resolve($actor);
                $allowed=true;
            } catch (\Throwable $denied) { /* Status stays readable with write gates OFF. */ }
        }
        $approve=false;
        if ($ready && ($config['fiscal_correction']['enabled'] ?? false)===true
            && trim((string)($config['fiscal_correction']['policy_version'] ?? ''))!=='') {
            try { (new InternalFiscalCorrectionScopeResolver((array)($config['fiscal_correction']['write_roles'] ?? [])))->resolve($actor); $approve=true; }
            catch (\Throwable $denied) {}
        }
        return ['fiscal_proposal'=>$ready,'approve_fiscal'=>$approve,'submit_fiscal_execution'=>$allowed];
    }
}
