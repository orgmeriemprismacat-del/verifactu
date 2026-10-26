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

    public function testNewDirectManualChargeRequiresSeparateExternalReceiptReference(): void
    {
        $policy = new ManualInstallmentReceiptIdentityPolicy();
        $valid = [
            'idempotency_key' => self::EVENT,
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'reference' => 'BANK-CONFIRMED-123',
        ];
        $policy->assertNewDirectChargeHasReceiptReference($valid);

        foreach ([
            ['reference' => null],
            ['reference' => ''],
            ['reference' => ' '],
            ['reference' => "REF\nX"],
            ['reference' => 'FRACCIO|ID_INSC:10|EVENT:BANK-123'],
            ['reference' => str_repeat('X', 121)],
            ['idempotency_key' => self::LEGACY],
            ['idempotency_key' => 'MANUAL|FRACCIO|EVENT:EVT|SPOOF'],
            ['movement_type' => 'REFUND'],
            ['method' => 'REDSYS'],
            ['source_channel' => 'WEB'],
        ] as $changed) {
            Assert::throws(
                SifException::class,
                static fn () => $policy->assertNewDirectChargeHasReceiptReference(
                    array_replace($valid, $changed)
                ),
                422
            );
        }
    }

    public function testNewDirectManualChargeCannotMintRedsysOrder(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new ManualInstallmentReceiptIdentityPolicy())->assertNewDirectChargeHasReceiptReference([
                'idempotency_key' => self::EVENT,
                'movement_type' => 'CHARGE',
                'method' => 'MANUAL',
                'source_channel' => 'INTRANET',
                'reference' => 'BANK-EXTERNAL-123',
                'ds_order' => '123456789012',
            ]);
        }, 409);
    }

}
