<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Bind UC-074 human approvals to the policy configured by the SIF server.
 * The signed caller may submit evidence, but cannot select a stale policy.
 */
final class FiscalCorrectionPolicyVersionGuard
{
    public function assertCurrent(array $classification, string $configuredVersion): void
    {
        $current = trim($configuredVersion);
        if ($current === '') {
            throw SifException::unavailable('UC-074 fiscal policy version is not configured');
        }

        $submitted = $classification['policy_version'] ?? null;
        if (!is_string($submitted) || trim($submitted) === ''
            || !hash_equals($current, trim($submitted))
        ) {
            throw SifException::conflict('UC-074 approval uses a stale or invalid fiscal policy version');
        }
    }
}
