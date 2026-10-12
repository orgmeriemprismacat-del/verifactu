<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder;
use Prisma\Sif\Service\PackPaymentCommercialStager;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/** No database required; rejects rounding and mismatched replay identity. */
final class PackMoneyExactnessTest
{
    public function testLegacyBuilderAcceptsExactCentsOnly(): void
    {
        $builder = new LegacyPackInvoicePayloadBuilder();
        $money = new \ReflectionMethod($builder, 'money');
        Assert::same('1.20', $money->invoke($builder, '1.2'));
        Assert::same('0.00', $money->invoke($builder, 0));
        foreach (['1.234', '2e2', '01.00', '-0.01', '0,05', '1.999'] as $invalid) {
            Assert::throws(SifException::class, fn() => $money->invoke($builder, $invalid), 422);
        }
        Assert::throws(SifException::class, fn() => $money->invoke($builder, 1.234), 422);
    }

    public function testTotalsUseIntegerCentsAndRejectInconsistentCoverage(): void
    {
        $builder = new LegacyPackInvoicePayloadBuilder();
        $totals = new \ReflectionMethod($builder, 'totals');
        $lines = [
            ['import_base' => '0.10', 'discount_amount' => '0.00', 'total' => '0.10'],
            ['import_base' => '0.30', 'discount_amount' => '0.10', 'total' => '0.20'],
        ];
        $result = $totals->invoke($builder, $lines);
        Assert::same('0.40', $result['import_base']);
        Assert::same('0.10', $result['discount']);
        Assert::same('0.30', $result['total']);
        $lines[1]['total'] = '0.21';
        Assert::throws(SifException::class, fn() => $totals->invoke($builder, $lines), 409);
    }

    public function testPackReplayNeverRoundsExtraPrecision(): void
    {
        foreach ([PackPaymentCommercialStager::class, RedsysPackPaymentIntentService::class] as $class) {
            $instance = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $method = new \ReflectionMethod($class, 'moneyEquals');
            Assert::same(true, $method->invoke($instance, '12.3', '12.30'));
            Assert::same(false, $method->invoke($instance, '12.300', '12.30'));
            Assert::same(false, $method->invoke($instance, '1e1', '10.00'));
            Assert::same(false, $method->invoke($instance, -1.2, '-1.20'));
        }
    }
}
