<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedInstallmentNetSharePlanner;
use Prisma\Sif\Tests\Support\Assert;

final class SharedInstallmentNetSharePlannerTest
{
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '22222222-2222-4222-8222-222222222222';

    private function lines(string $coveredA = '0.00', string $coveredB = '0.00'): array
    {
        return [
            ['uuid_line' => self::A, 'ordinal' => 1, 'net_amount' => '120.00', 'covered_before' => $coveredA],
            ['uuid_line' => self::B, 'ordinal' => 2, 'net_amount' => '80.00', 'covered_before' => $coveredB],
        ];
    }

    public function testFirstEightyEurosAreSplit48And32(): void
    {
        $shares = (new SharedInstallmentNetSharePlanner())->plan($this->lines(), '80.00');
        Assert::same('48.00', $shares[self::A]);
        Assert::same('32.00', $shares[self::B]);
    }

    public function testThreeInstallmentsConserveExactlyTwoHundredEuros(): void
    {
        $planner = new SharedInstallmentNetSharePlanner();
        $one = $planner->plan($this->lines(), '80.00');
        $two = $planner->plan($this->lines($one[self::A], $one[self::B]), '60.00');
        Assert::same('36.00', $two[self::A]);
        Assert::same('24.00', $two[self::B]);
        $last = $planner->plan($this->lines('84.00', '56.00'), '60.00');
        Assert::same('36.00', $last[self::A]);
        Assert::same('24.00', $last[self::B]);
    }

    public function testOneCentRemainderGoesToEarlierOrdinal(): void
    {
        $planner = new SharedInstallmentNetSharePlanner();
        $lines = [
            ['uuid_line' => self::A, 'ordinal' => 1, 'net_amount' => '0.01', 'covered_before' => '0.00'],
            ['uuid_line' => self::B, 'ordinal' => 2, 'net_amount' => '0.01', 'covered_before' => '0.00'],
        ];
        $one = $planner->plan($lines, '0.01');
        Assert::same('0.01', $one[self::A]);
        Assert::same('0.00', $one[self::B]);
        $lines[0]['covered_before'] = '0.01';
        $last = $planner->plan($lines, '0.01');
        Assert::same('0.00', $last[self::A]);
        Assert::same('0.01', $last[self::B]);
    }

    public function testFullyCoveredCommercialLineCannotReceiveMoneyAgain(): void
    {
        $shares = (new SharedInstallmentNetSharePlanner())->plan($this->lines('120.00', '0.00'), '50.00');
        Assert::same('0.00', $shares[self::A]);
        Assert::same('50.00', $shares[self::B]);
    }

    public function testOverCoverageAndSubcentsAreRejected(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedInstallmentNetSharePlanner())->plan($this->lines('120.00', '60.00'), '21.00'), 409
        );
        Assert::throws(SifException::class, fn () =>
            (new SharedInstallmentNetSharePlanner())->plan($this->lines(), '1.001'), 422
        );
    }

    public function testDuplicateLinesAndStaleCoveredAmountsAreRejected(): void
    {
        $duplicated = $this->lines();
        $duplicated[1]['uuid_line'] = self::A;
        Assert::throws(SifException::class, fn () =>
            (new SharedInstallmentNetSharePlanner())->plan($duplicated, '1.00'), 409
        );
        Assert::throws(SifException::class, fn () =>
            (new SharedInstallmentNetSharePlanner())->plan($this->lines('120.01'), '1.00'), 409
        );
    }
}
