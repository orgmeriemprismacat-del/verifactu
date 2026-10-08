<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class CrossChannelOriginCoverageAuditScriptTest
{
    public function testCrossChannelInventoryScriptIsReadOnlyAndNonProduction(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/audit-cross-channel-origin-coverage.php'
        );
        if ($source === false) {
            Assert::fail('Could not read cross-channel origin coverage audit script');
        }

        Assert::stringContainsString('CrossChannelOriginCoverageAuditService', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);
        Assert::stringContainsString('ConnectionFactory::make($config)', $source);

        $this->assertReadOnly($source);
    }

    public function testFractionCapacityAuditUsesLegacyReadOnlySnapshot(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/audit-redsys-course-fraction-capacity.php'
        );
        if ($source === false) {
            Assert::fail('Could not read Redsys course fraction capacity audit script');
        }

        Assert::stringContainsString('CrossChannelOriginCoverageAuditService', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('REDSYS_COURSE_FRACTION_CANDIDATE', $source);
        Assert::stringContainsString('A_PAGAR', $source);
        Assert::stringContainsString('OVER_LEGACY_A_PAGAR', $source);
        Assert::stringContainsString('does_not_exceed_legacy_a_pagar', $source);
        Assert::stringContainsString('capacity_interpretation', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);

        $this->assertReadOnly($source);
    }

    public function testFiscalOriginClaimReadinessPreflightIsReadOnlyAndFailClosed(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-fiscal-origin-claim.php'
        );
        if ($source === false) {
            Assert::fail('Could not read fiscal-origin claim readiness preflight');
        }

        Assert::stringContainsString('CrossChannelOriginCoverageAuditService', $source);
        Assert::stringContainsString('NOT_READY_FOR_SHARED_CLAIM', $source);
        Assert::stringContainsString('READY_AFTER_FRACTION_CAPACITY_REVIEW', $source);
        Assert::stringContainsString('READY_FOR_EXCLUSIVE_SHARED_CLAIM_BASELINE', $source);
        Assert::stringContainsString('semantic_model_ready', $source);
        Assert::stringContainsString('capacity_review_required', $source);
        Assert::stringContainsString('claimImplementationReady', $source);
        Assert::stringContainsString('exit($claimImplementationReady ? 0 : 2)', $source);
        Assert::stringContainsString('MULTI_BILLING_ORIGIN_REVIEW', $source);
        Assert::stringContainsString('UC004_DUPLICATE_OR_HISTORICAL_REVIEW', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);

        $this->assertReadOnly($source);
    }

    private function assertReadOnly(string $source): void
    {
        foreach ([
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            'REPLACE INTO',
            'issueInvoice(',
            'registerPayment(',
        ] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail('Coverage audit script must be read-only: ' . $forbidden);
            }
        }
    }
}
