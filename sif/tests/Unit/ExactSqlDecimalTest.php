<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class ExactSqlDecimalTest
{
    public function testPreservesCentsBeyondFloatingPointSafePrecision(): void
    {
        Assert::same('90071992547409.93', ExactSqlDecimal::normalize('90071992547409.93'));
        Assert::same('90071992547409.92', ExactSqlDecimal::normalize('90071992547409.92'));
    }

    public function testNormalizesSqlZeroAndNegativeZero(): void
    {
        Assert::same('0.00', ExactSqlDecimal::normalize(0));
        Assert::same('0.00', ExactSqlDecimal::normalize('000.0'));
        Assert::same('0.00', ExactSqlDecimal::normalize('-0.00'));
    }

    public function testPreservesNegativeAggregate(): void
    {
        Assert::same('-12.30', ExactSqlDecimal::normalize('-00012.3'));
    }

    public function testNeverSilentlyRoundsSubCentValues(): void
    {
        Assert::throws(SifException::class, static fn () => ExactSqlDecimal::normalize('1.001'), 409);
    }

    public function testRejectsExponentNullFloatAndExcessiveSize(): void
    {
        foreach (['1e3', null, 1.2, 'NaN', '12345678901234567.00', '1,20', ''] as $invalid) {
            Assert::throws(SifException::class, static fn () => ExactSqlDecimal::normalize($invalid), 409);
        }
    }
}
