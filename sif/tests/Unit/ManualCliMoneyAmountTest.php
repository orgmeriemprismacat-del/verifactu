<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualCliMoneyAmount;
use Prisma\Sif\Tests\Support\Assert;

final class ManualCliMoneyAmountTest
{
    public function testPositiveCentAndDecimalAmounts(): void
    {
        Assert::same('0.01', ManualCliMoneyAmount::normalize('0.01'));
        Assert::same('10.50', ManualCliMoneyAmount::normalize('10.5'));
        Assert::same('10.00', ManualCliMoneyAmount::normalize(10));
        Assert::same('9999999999.99', ManualCliMoneyAmount::normalize('9999999999.99'));
    }

    public function testRejectsSubcentRatherThanRoundingTheBankReceipt(): void
    {
        Assert::throws(SifException::class, fn () =>
            ManualCliMoneyAmount::normalize('12.001'), 422);
    }

    public function testRejectsZeroNegativeAndScientificNotation(): void
    {
        foreach (['0.00', '0', '-0.01', '1e2', '00.01'] as $bad) {
            Assert::throws(SifException::class, fn () =>
                ManualCliMoneyAmount::normalize($bad), 422);
        }
    }

    public function testRejectsFloatAndCommaInputBeforeItCanBeRounded(): void
    {
        Assert::throws(SifException::class, fn () =>
            ManualCliMoneyAmount::normalize(1.235), 422);
        Assert::throws(SifException::class, fn () =>
            ManualCliMoneyAmount::normalize('1,23'), 422);
    }
}
