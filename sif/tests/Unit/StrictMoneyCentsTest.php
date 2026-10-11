<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class StrictMoneyCentsTest
{
    public function testCentsAreExactAtLargeAmounts(): void
    {
        Assert::same(9007199254740993, StrictMoneyCents::parse('90071992547409.93'));
        Assert::same(9007199254740992, StrictMoneyCents::parse('90071992547409.92'));
    }

    public function testWholeAndSingleDecimalAmounts(): void
    {
        Assert::same(0, StrictMoneyCents::parse('0'));
        Assert::same(100, StrictMoneyCents::parse('1'));
        Assert::same(101, StrictMoneyCents::parse('1.01'));
        Assert::same(120, StrictMoneyCents::parse('1,2'));
        Assert::same(-100, StrictMoneyCents::parse('-1'));
    }

    public function testRejectsSubcentAmounts(): void
    {
        foreach (['1.001', '0.009', '10,123'] as $invalid) {
            Assert::throws(SifException::class, fn () => StrictMoneyCents::parse($invalid), 422);
        }
    }

    public function testRejectsInvalidOrOversizedAmounts(): void
    {
        foreach (['', 'x', '1e3', 'NaN', '1.', '1234567890123456.00'] as $invalid) {
            Assert::throws(SifException::class, fn () => StrictMoneyCents::parse($invalid), 422);
        }
    }
}
