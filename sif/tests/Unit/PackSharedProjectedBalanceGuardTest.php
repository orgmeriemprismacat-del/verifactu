<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackSharedProjectedBalanceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class PackSharedProjectedBalanceGuardTest
{
    public function testFirstFractionWithExactZeroProjection(): void
    {
        PackSharedProjectedBalanceGuard::assertMatches(
            ['legacy_paid_before' => '0.00', 'legacy_pending_amount' => '80.00'],
            '80.00', '0.00', '50.00'
        );
        Assert::same(true, true);
    }

    public function testSecondFractionRetainsPriorConfirmedCharge(): void
    {
        PackSharedProjectedBalanceGuard::assertMatches(
            ['legacy_paid_before' => '50.00', 'legacy_pending_amount' => '30.00'],
            '80.00', '50.00', '30.00'
        );
        Assert::same(true, true);
    }

    public function testPreissuedF1CanReceiveFullReceiptWithoutPriorPayment(): void
    {
        // Existing invoice coverage is classified in the routing ledger, not
        // inferred from the payment balance or from this WEB projection.
        PackSharedProjectedBalanceGuard::assertMatches([], '80.00', '0.00', '80.00');
        Assert::same(true, true);
    }

    public function testOneCentFractionDoesNotRound(): void
    {
        PackSharedProjectedBalanceGuard::assertMatches(
            ['legacy_paid_before' => '79.99', 'legacy_pending_amount' => '0.01'],
            '80.00', '79.99', '0.01'
        );
        Assert::same(true, true);
    }

    public function testStaleWebProjectionStopsCharge(): void
    {
        Assert::throws(SifException::class, fn () =>
            PackSharedProjectedBalanceGuard::assertMatches(
                ['legacy_paid_before' => '20.00', 'legacy_pending_amount' => '60.00'],
                '80.00', '30.00', '50.00'
            ));
    }

    public function testMissingFractionProjectionStopsCharge(): void
    {
        Assert::throws(SifException::class, fn () =>
            PackSharedProjectedBalanceGuard::assertMatches([], '80.00', '20.00', '50.00'));
        Assert::throws(SifException::class, fn () =>
            PackSharedProjectedBalanceGuard::assertMatches([], '80.00', '0.00', '50.00'));
    }

    public function testExtraPrecisionOrTamperedPendingStopsCharge(): void
    {
        Assert::throws(SifException::class, fn () =>
            PackSharedProjectedBalanceGuard::assertMatches(
                ['legacy_paid_before' => '20.001', 'legacy_pending_amount' => '59.999'],
                '80.00', '20.00', '50.00'
            ));
        Assert::throws(SifException::class, fn () =>
            PackSharedProjectedBalanceGuard::assertMatches(
                ['legacy_paid_before' => '20.00', 'legacy_pending_amount' => '70.00'],
                '80.00', '20.00', '50.00'
            ));
    }

    public function testOverpaymentRejectedAgainstFiscalLedger(): void
    {
        Assert::throws(SifException::class, fn () =>
            PackSharedProjectedBalanceGuard::assertMatches(
                ['legacy_paid_before' => '20.00', 'legacy_pending_amount' => '60.00'],
                '80.00', '20.00', '60.01'
            ));
    }
}
