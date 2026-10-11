<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ClaimPaymentBalanceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class ClaimPaymentBalancePrecisionTest
{
    private function fromCents(int $cents): string
    {
        $method = new \ReflectionMethod(ClaimPaymentBalanceGuard::class, 'fromCents');
        return $method->invoke(new ClaimPaymentBalanceGuard(), $cents);
    }

    public function testPreservesCentPrecisionAboveFloatLimit(): void
    {
        Assert::same('90071992547409.93', $this->fromCents(9007199254740993));
        Assert::same('90071992547409.92', $this->fromCents(9007199254740992));
    }

    public function testFormatsSmallAndZeroAmounts(): void
    {
        Assert::same('0.00', $this->fromCents(0));
        Assert::same('0.01', $this->fromCents(1));
        Assert::same('0.10', $this->fromCents(10));
        Assert::same('1.01', $this->fromCents(101));
    }

    public function testRejectsNegativeBalance(): void
    {
        Assert::throws(SifException::class, fn () => $this->fromCents(-1), 409);
    }

    public function testRejectsMoreThanTwoDecimalsInsteadOfRounding(): void
    {
        $method = new \ReflectionMethod(ClaimPaymentBalanceGuard::class, 'toCents');
        Assert::throws(SifException::class, fn () => $method->invoke(new ClaimPaymentBalanceGuard(), '1.001'), 422);
    }
}
