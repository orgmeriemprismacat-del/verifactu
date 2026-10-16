<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualInstallmentReceiptIdentityPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class ManualInstallmentReceiptIdentityPolicyTest
{
    private const LEGACY = 'MANUAL|FRACCIO|ID_INSC:10|DATA:2026-06-12|IMPORT:40.00|USUARI:adam';
    private const EVENT = 'MANUAL|FRACCIO|EVENT:BANK-123';

    public function testNewLegacyAmbiguousReceiptIsRejected(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new ManualInstallmentReceiptIdentityPolicy())->assertNewReceiptIdentity(self::LEGACY, false);
        }, 422);
    }

    public function testExistingLegacyReceiptIsReplayOnly(): void
    {
        (new ManualInstallmentReceiptIdentityPolicy())->assertNewReceiptIdentity(self::LEGACY, true);
    }

    public function testImmutableEventWorksForNewAndReusedReceipts(): void
    {
        $policy = new ManualInstallmentReceiptIdentityPolicy();
        $policy->assertNewReceiptIdentity(self::EVENT, false);
        $policy->assertNewReceiptIdentity(self::EVENT, true);
    }
}
