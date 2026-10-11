<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysFullInvoiceAmountGuard;
use Prisma\Sif\Tests\Support\Assert;

final class RedsysFullInvoiceAmountGuardTest
{
    public function testExactPackAndGroupAmounts(): void
    {
        $guard = new RedsysFullInvoiceAmountGuard();
        $guard->assertExactReceiptCoverage('210.00', '210.0', 'PACK');
        $guard->assertExactReceiptCoverage('90071992547409.93', '90071992547409.93', 'GRUP');
    }

    public function testOneCentDifferenceFailsClosed(): void
    {
        $guard = new RedsysFullInvoiceAmountGuard();
        Assert::throws(SifException::class, static function () use ($guard): void {
            $guard->assertExactReceiptCoverage('90071992547409.93', '90071992547409.92', 'PACK');
        }, 409);
        Assert::throws(SifException::class, static function () use ($guard): void {
            $guard->assertExactReceiptCoverage('200.00', '40.00', 'GRUP');
        }, 409);
    }

    public function testDoesNotSilentlyRoundSubcentsOrAcceptFloats(): void
    {
        $guard = new RedsysFullInvoiceAmountGuard();
        foreach (['1.001', '1e2', '', '-1.00', '0.00'] as $invalid) {
            Assert::throws(SifException::class, static function () use ($guard, $invalid): void {
                $guard->canonicalNotificationAmount($invalid, 'PACK');
            }, 422);
        }
        Assert::throws(SifException::class, static function () use ($guard): void {
            $guard->assertExactReceiptCoverage('10.00', 10.0, 'GRUP');
        }, 422);
        Assert::throws(SifException::class, static function () use ($guard): void {
            $guard->assertExactReceiptCoverage('10.00', null, 'PACK');
        }, 422);
    }

    public function testNotificationFormattingIsCentExact(): void
    {
        $guard = new RedsysFullInvoiceAmountGuard();
        Assert::same('0.01', $guard->canonicalNotificationAmount('0.01', 'PACK'));
        Assert::same('12.30', $guard->canonicalNotificationAmount('12.3', 'GRUP'));
        Assert::same('12.00', $guard->canonicalNotificationAmount(12, 'GRUP'));
        Assert::same('90071992547409.93', $guard->canonicalNotificationAmount('90071992547409.93', 'PACK'));
    }
}
