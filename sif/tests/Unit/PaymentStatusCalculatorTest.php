<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentStatusCalculatorTest
{
    public function testPendingWhenNoAmountAssigned(): void
    {
        Assert::same('PENDING', (new PaymentStatusCalculator())->calculate('120.00', '0.00', '0.00'));
    }

    public function testPaidWhenAssignedEqualsTotal(): void
    {
        Assert::same('PAID', (new PaymentStatusCalculator())->calculate('120.00', '120.00', '0.00'));
    }

    public function testPartialWhenAssignedIsLowerThanTotal(): void
    {
        Assert::same('PARTIAL', (new PaymentStatusCalculator())->calculate('120.00', '60.00', '0.00'));
    }

    public function testOverpaidWhenAssignedIsHigherThanTotal(): void
    {
        Assert::same('OVERPAID', (new PaymentStatusCalculator())->calculate('120.00', '130.00', '0.00'));
    }

    public function testPartiallyRefundedWhenRefundLeavesPositiveNetAmount(): void
    {
        Assert::same('PARTIALLY_REFUNDED', (new PaymentStatusCalculator())->calculate('120.00', '120.00', '40.00'));
    }

    public function testRefundedWhenRefundCancelsNetAmount(): void
    {
        Assert::same('REFUNDED', (new PaymentStatusCalculator())->calculate('120.00', '120.00', '120.00'));
    }

    public function testRejectsSubCentInsteadOfTruncating(): void
    {
        Assert::throws(SifException::class, fn () => (new PaymentStatusCalculator())->calculate('10.001', '10.00', '0.00'), 422);
        Assert::throws(SifException::class, fn () => (new PaymentStatusCalculator())->calculate('10.00', '10.009', '0.00'), 422);
    }

    public function testRejectsInvalidStrings(): void
    {
        foreach (['', 'oops', '1e3', 'NaN', '12.'] as $invalid) {
            Assert::throws(SifException::class, fn () => (new PaymentStatusCalculator())->calculate($invalid, '0.00', '0.00'), 422);
        }
    }

    public function testPreservesSingleCentAboveFloatExactIntegerRange(): void
    {
        Assert::same('PARTIAL', (new PaymentStatusCalculator())->calculate('90071992547409.93', '90071992547409.92', '0.00'));
        Assert::same('OVERPAID', (new PaymentStatusCalculator())->calculate('90071992547409.93', '90071992547409.94', '0.00'));
    }

    public function testAcceptsCommaAndOneDecimal(): void
    {
        Assert::same('PAID', (new PaymentStatusCalculator())->calculate('12,3', '12.30', '0'));
    }

    public function testRejectsAmountsBeyondIntegerCentsCapacity(): void
    {
        Assert::throws(SifException::class, fn () => (new PaymentStatusCalculator())->calculate('9999999999999999.00', '0.00', '0.00'), 422);
    }
}
