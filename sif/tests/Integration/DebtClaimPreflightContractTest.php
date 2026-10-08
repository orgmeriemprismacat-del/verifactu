<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class DebtClaimPreflightContractTest
{
    public function testPreflightChecksUc012SchemaAndMigrationLedger(): void
    {
        $root = dirname(__DIR__, 3);
        $script = file_get_contents(
            $root . '/sif/scripts/preflight-debt-claim.php'
        );

        if ($script === false) {
            Assert::fail('Unable to read UC-012 preflight script');
        }

        foreach ([
            'lifecycle_enabled',
            'debt_claim_manage_roles_configured',
            'extension_guard_mode_explicit',
            'debt_claim_case_columns',
            'debt_claim_event_columns',
            'notification_cancellation_columns',
            'uc012_case_migration_ledger',
            'uc012_notification_migration_ledger',
            'legacy_claim_columns',
        ] as $check) {
            Assert::stringContainsString($check, $script);
        }

        Assert::stringContainsString(
            'migrationMatchesLedger',
            $script
        );
        Assert::stringContainsString(
            'hash_file',
            $script
        );
        Assert::stringContainsString(
            'sif_schema_migration',
            $script
        );
        Assert::stringContainsString(
            '2026_10_08_000001_add_debt_claim_case.sql',
            $script
        );
        Assert::stringContainsString(
            '2026_10_08_000002_add_notification_cancellation.sql',
            $script
        );
    }
}
