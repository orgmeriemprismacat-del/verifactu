<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InternalApiReplayRetentionScriptTest
{
    public function testCleanupIsDryRunByDefaultAndRequiresExplicitApply(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/cleanup-internal-api-requests.php');
        if ($source === false) {
            Assert::fail('Could not read internal API replay cleanup script');
        }

        foreach ([
            "PHP_SAPI !== 'cli'",
            "in_array('--apply', \$argv, true)",
            'minimumRetention',
            'max(3600, $clockSkew * 4)',
            'SELECT COUNT(*) FROM internal_api_request',
            'DELETE FROM internal_api_request',
            "'apply' => \$apply",
            "'candidate_rows' => \$candidates",
            "'deleted_rows' => \$deleted",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        $deletePosition = strpos($source, "if (\$apply && \$candidates > 0)");
        $deleteStatement = strpos($source, 'DELETE FROM internal_api_request');
        if ($deletePosition === false || $deleteStatement === false || $deleteStatement < $deletePosition) {
            Assert::fail('Replay cleanup DELETE must remain behind the explicit --apply guard.');
        }
    }
}
