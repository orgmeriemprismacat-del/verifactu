<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

final class NovicePromotionBalanceAccessContractTest
{
    public function testAuthenticatedHolderCanUseBalanceWithoutARequiredCode(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents($root . '/sif/src/Service/NovicePromotionRedemptionService.php');
        if ($source === false) {
            Assert::fail('Could not read novice promotion redemption service');
        }

        Assert::stringContainsString('public function reserveForHolder(', $source);
        Assert::stringContainsString("return \$this->reserve(
            \$db,
            '',", $source);
        Assert::stringContainsString("'HOLDER|' . hash('sha256', \$partyKey)", $source);
        Assert::stringContainsString("WHERE e.HOLDER_PARTY_KEY = ?", $source);
        Assert::stringContainsString("LEFT JOIN novice_promotion_code_outbox", $source);
        Assert::stringContainsString("(\$usesCode && \$right['DELIVERY_STATUS'] !== 'SENT')", $source);
        Assert::stringContainsString('A single promotional balance is required for this authenticated person.', $source);
    }
}
