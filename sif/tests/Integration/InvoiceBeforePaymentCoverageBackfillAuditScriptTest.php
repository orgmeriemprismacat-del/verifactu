<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentCoverageBackfillAuditScriptTest
{
    public function testBackfillPreflightIsReadOnlyAndFailClosed(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-uc004-coverage-backfill.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-004 coverage backfill preflight');
        }

        Assert::stringContainsString('InvoiceBeforePaymentCoverageBackfillAuditService', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);
        Assert::stringContainsString('SAFE_FOR_UC004_COVERAGE_BACKFILL', $source);
        Assert::stringContainsString('RECONCILIATION_REQUIRED_BEFORE_BACKFILL', $source);
        Assert::stringContainsString("exit(($result['safe_for_backfill'] ?? false) ? 0 : 2)", $source);

        foreach ([
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            'REPLACE INTO',
            'run-migrations',
            'issueInvoice(',
        ] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail('UC-004 backfill preflight must be read-only: ' . $forbidden);
            }
        }
    }
}
