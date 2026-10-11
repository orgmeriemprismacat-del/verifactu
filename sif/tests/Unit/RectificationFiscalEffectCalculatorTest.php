<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RectificationFiscalEffectCalculator;
use Prisma\Sif\Tests\Support\Assert;

final class RectificationFiscalEffectCalculatorTest
{
    public function testDifferencesUsesSignedDeltaWithoutCreatingRefund(): void
    {
        Assert::same('-30.00', (new RectificationFiscalEffectCalculator())->effect('DIFERENCIES', '-30.00'));
        Assert::same('20.00', (new RectificationFiscalEffectCalculator())->effect('DIFERENCIES', '20.00'));
    }

    public function testSubstitutionUsesFinalMinusOriginalNotFacialAmount(): void
    {
        Assert::same('-30.00', (new RectificationFiscalEffectCalculator())->effect('SUBSTITUCIO', '120.00', '150.00'));
        Assert::same('20.00', (new RectificationFiscalEffectCalculator())->effect('SUBSTITUCIO', '170.00', '150.00'));
    }

    public function testSubstitutionOfPreviousNegativeRectificationIsMathematicallySupported(): void
    {
        // AEAT R-on-R S example: previous R -1000, corrected R -800 => +200.
        // The business permission to issue R-on-R is NOT granted here.
        Assert::same('200.00', (new RectificationFiscalEffectCalculator())->effect('SUBSTITUCIO', '-800.00', '-1000.00'));
    }

    public function testZeroFinalSubstitutionIsDistinctFromZeroFiscalEffect(): void
    {
        Assert::same('-150.00', (new RectificationFiscalEffectCalculator())->effect('SUBSTITUCIO', '0.00', '150.00'));
        Assert::same('0.00', (new RectificationFiscalEffectCalculator())->effect('SUBSTITUCIO', '150.00', '150.00'));
    }

    public function testRejectsMissingOriginalTotalInSubstitution(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new RectificationFiscalEffectCalculator())->effect('SUBSTITUCIO', '120.00'), 422);
    }

    public function testRejectsInvalidModesAndImpreciseAmounts(): void
    {
        foreach (['', 'REEMISSIO', 'S'] as $mode) {
            Assert::throws(SifException::class, fn () =>
                (new RectificationFiscalEffectCalculator())->effect($mode, '100.00', '90.00'), 422);
        }
        foreach (['1.999', '1e3', '-0.00', ' 20.00', '20,00', 'abc', '9999999999999.00'] as $amount) {
            Assert::throws(SifException::class, fn () =>
                (new RectificationFiscalEffectCalculator())->effect('DIFERENCIES', $amount), 422);
        }
    }

    public function testRejectsSubstitutionEffectOutsideSupportedPrecision(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new RectificationFiscalEffectCalculator())->effect(
                'SUBSTITUCIO', '999999999999.99', '-999999999999.99'
            ), 422);
    }
}
