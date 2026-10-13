<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\EnrollmentCancellationFundReconciliationService;
use Prisma\Sif\Tests\Support\Assert;

final class EnrollmentCancellationFundReconciliationMoneyTest
{
    public function testConfirmedAllocationCentsStayExactWithoutFloat(): void
    {
        $money = $this->moneyMethod();
        foreach ([
            '10.5' => '10.50',
            '00010.05' => '10.05',
            '9999999999.99' => '9999999999.99',
            '0.01' => '0.01',
            '0' => '0.00',
        ] as $source => $expected) {
            // PHP coerces the numeric array key '0' to int even in strict mode.
            Assert::same($expected, $money((string) $source));
        }
    }

    public function testOverprecisionOrExponentCannotCreateSourceFundLots(): void
    {
        $money = $this->moneyMethod();
        foreach (['10.005', '1e2', '-10.00', '10000000000.00', 'not-a-number'] as $invalid) {
            Assert::throws(SifException::class, fn () => $money($invalid), 422);
        }
    }

    private function moneyMethod(): \Closure
    {
        $service = (new \ReflectionClass(EnrollmentCancellationFundReconciliationService::class))
            ->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(EnrollmentCancellationFundReconciliationService::class, 'money');
        return static fn (string $value): string => $method->invoke($service, $value);
    }
}
