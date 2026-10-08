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
