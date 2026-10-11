<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseFractionDiscountAllocator;
use Prisma\Sif\Tests\Support\Assert;

final class CourseFractionDiscountAllocatorTest
{
    public function testPrismaStudentDiscountIsExactlyConservedAcrossTwoInstallments(): void
    {
        $allocator = new CourseFractionDiscountAllocator();
        $discount = [
            'origin' => 'ALUMNE_PRISMA',
            'mode' => 'FIXED_PRICE',
            'base' => '110.00',
            'amount' => '20.00',
        ];
        $first = $allocator->apportion($discount, '90.00', '0.00', '50.00');
        $second = $allocator->apportion($discount, '90.00', '50.00', '40.00');

        Assert::same('61.11', $first['base']);
        Assert::same('11.11', $first['amount']);
        Assert::same('48.89', $second['base']);
        Assert::same('8.89', $second['amount']);
        Assert::same('CUMULATIVE_CENTS_V1', $first['allocation_version']);
        Assert::same('110.00', $second['contract_gross']);
        Assert::same('20.00', $second['contract_discount']);
        Assert::same('90.00', $second['contract_net']);
        Assert::same('ALUMNE_PRISMA', $second['origin']);
    }

    public function testRejectsBrokenContractDiscountAndAmountOverflow(): void
    {
        $allocator = new CourseFractionDiscountAllocator();
        Assert::throws(SifException::class, static function () use ($allocator): void {
            $allocator->apportion(
                ['base' => '110.00', 'amount' => '19.99'], '90.00', '0.00', '50.00'
            );
        }, 409);

        Assert::throws(SifException::class, static function () use ($allocator): void {
            $allocator->apportion(
                ['base' => '110.00', 'amount' => '20.00'], '90.00', '50.00', '40.01'
            );
        }, 409);

        Assert::throws(SifException::class, static function () use ($allocator): void {
            $allocator->apportion(
                ['base' => '110.00', 'amount' => '20.00'], '90.00', '50.00', '40.001'
            );
        }, 422);
    }
}
