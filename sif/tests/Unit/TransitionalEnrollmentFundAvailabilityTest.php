<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentFundAvailabilityTest
{
    public function testActiveEnrollmentOnlyReleasesExcess(): void
    {
        $result = Availability::calculate(12000, 12000, 9000, 1000, true, true);
        Assert::same('CALCULATED', $result['status']);
        Assert::same(2000, $result['available_cents']);
        Assert::same(12000, $result['protected_cents'] + $result['reserved_cents'] + $result['available_cents']);
    }

    public function testCancelledEnrollmentPreservesReleasedReceiptsMinusRetentionAndReservation(): void
    {
        $result = Availability::calculate(6000, 6000, 1000, 2000, true, true);
        Assert::same(3000, $result['available_cents']);
    }

    public function testPriorInvoiceAndUnpaidAmountsAreNotMoney(): void
    {
        Assert::same(0, Availability::calculate(0, 0, 12000, 0, true, true)['available_cents']);
        Assert::same(0, Availability::calculate(6000, 6000, 12000, 0, true, true)['available_cents']);
    }

    public function testMissingOrConflictingEvidenceFailsClosed(): void
    {
        foreach ([
            Availability::calculate(12000, 12000, 0, null, true, true),
            Availability::calculate(12000, 12000, null, 0, true, true),
            Availability::calculate(12000, 12000, 0, 0, false, true),
            Availability::calculate(12000, 12000, 0, 0, true, false),
            Availability::calculate(12000, 10000, 0, 0, true, true),
            Availability::calculate(12000, 12000, 11000, 2000, true, true),
        ] as $result) {
            Assert::same('REVIEW', $result['status']);
            Assert::same(0, $result['available_cents']);
        }
    }

    public function testNegativeInputIsInvalid(): void
    {
        Assert::throws(SifException::class, fn () =>
            Availability::calculate(12000, 12000, 0, -1, true, true), 422);
    }
}
