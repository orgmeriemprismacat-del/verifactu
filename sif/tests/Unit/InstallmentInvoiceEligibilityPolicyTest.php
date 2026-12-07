<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InstallmentInvoiceEligibilityPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class InstallmentInvoiceEligibilityPolicyTest
{
    public function testAcceptsUnrectifiedActiveIssuedInvoices(): void
    {
        $policy = new InstallmentInvoiceEligibilityPolicy();
        foreach (['F1', 'F2'] as $type) {
            $policy->assertCanAllocate([
                'ESTAT_FACTURA' => 'ISSUED',
                'TIPUS_SERIE' => 'A',
                'TIPUS_FACTURA' => $type,
            ], false);
        }
    }

    public function testRejectsInactiveSeriesRectificationsAndUnknownStatus(): void
    {
        $policy = new InstallmentInvoiceEligibilityPolicy();
        $issued = [
            'ESTAT_FACTURA' => 'ISSUED',
            'TIPUS_SERIE' => 'A',
            'TIPUS_FACTURA' => 'F1',
        ];
        foreach ([
            ['ESTAT_FACTURA' => 'CANCELLED'],
            ['ESTAT_FACTURA' => 'RECTIFIED'],
            ['ESTAT_FACTURA' => null],
            ['TIPUS_SERIE' => 'R'],
            ['TIPUS_FACTURA' => 'R1'],
            ['TIPUS_FACTURA' => null],
        ] as $override) {
            Assert::throws(
                SifException::class,
                fn () => $policy->assertCanAllocate(array_replace($issued, $override), false),
                409
            );
        }
    }

    public function testRejectsLinkedRectificationEvenIfOriginalStillIssued(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new InstallmentInvoiceEligibilityPolicy())->assertCanAllocate([
                'ESTAT_FACTURA' => 'ISSUED',
                'TIPUS_SERIE' => 'A',
                'TIPUS_FACTURA' => 'F1',
            ], true);
        }, 409);
    }
}
