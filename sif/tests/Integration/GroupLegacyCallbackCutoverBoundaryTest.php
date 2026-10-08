<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GroupLegacyCallbackCutoverBoundaryTest
{
    public function testLegacyGroupCallbacksRequireCutoverAndDrainBeforeRetirement(): void
    {
        $root = dirname(__DIR__, 3);
        foreach ([
            $root . '/codi-drive/web-actual/realitzaPagamentGrupAutomatic.php',
            $root . '/codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentGrupAutomatic.php',
        ] as $path) {
            $source = file_get_contents($path);
            if (!is_string($source)) {
                Assert::fail('Could not read legacy group callback: ' . $path);
            }

            Assert::stringContainsString(
                "getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED')",
                $source
            );
            Assert::stringContainsString(
                "getenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED')",
                $source
            );
            Assert::stringContainsString(
                '$groupSifCutover',
                $source
            );
            Assert::stringContainsString(
                '$groupLegacyDrainConfirmed',
                $source
            );
            Assert::stringContainsString(
                "strtoupper(trim((string) (\$_GET['tipusInsc'] ?? ''))) === 'G'",
                $source
            );
            Assert::stringContainsString(
                'http_response_code(410)',
                $source
            );
            Assert::stringContainsString(
                "exit('El callback legacy de grup està retirat.')",
                $source
            );
        }
    }
}
