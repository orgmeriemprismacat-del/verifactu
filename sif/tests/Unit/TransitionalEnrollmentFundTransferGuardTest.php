<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard as Guard;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentFundTransferGuardTest
{
    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';

    public function testSamePlanRegardlessOfOrder(): void
    {
        Guard::assertSamePlan([self::A=>1000,self::B=>2000],[self::B=>2000,self::A=>1000]);
        Assert::same(true,true);
    }

    public function testOneTransferCannotMixPhysicalReceiptRoots(): void
    {
        $parts=[self::A=>1000,self::B=>2000];
        Guard::assertSingleRootPlan($parts,[self::A=>self::A,self::B=>self::A]);
        foreach ([
            [self::A=>self::A,self::B=>self::B],
            [self::A=>self::A],
            [self::A=>self::A,self::B=>'unknown'],
        ] as $roots) {
            $failed=false;
            try { Guard::assertSingleRootPlan($parts,$roots); }
            catch (\DomainException) { $failed=true; }
            Assert::same(true,$failed);
        }
    }

    public function testSameTotalDoesNotAuthorizeDifferentLot(): void
    {
        foreach ([
            [self::B=>3000],
            [self::A=>2000,self::B=>1000],
            [self::A=>0,self::B=>3000],
            [],
            ['unverified'=>3000],
        ] as $actual) {
            $failed=false;
            try {
                Guard::assertSamePlan([self::A=>1000,self::B=>2000],$actual);
            } catch (\DomainException) {
                $failed=true;
            }
            Assert::same(true,$failed);
        }
    }
}
