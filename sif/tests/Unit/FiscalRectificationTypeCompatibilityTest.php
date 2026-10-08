<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRectificationTypeCompatibility;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalRectificationTypeCompatibilityTest
{
    public function testFullInvoiceRejectsR5(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F1'],
                'R5'
            ),
            409
        );
    }

    public function testF2SourceFailsClosedUntilBusinessFlowIsAccredited(): void
    {
        foreach (['R1', 'R2', 'R3', 'R4', 'R5'] as $type) {
            Assert::throws(
                SifException::class,
                fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                    ['TIPUS_FACTURA' => 'F2'],
                    $type
                ),
                409
            );
        }
    }

    public function testRejectsInconsistentOrdinarySeriesAndType(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                [
                    'TIPUS_FACTURA' => 'F1',
                    'TIPUS_SERIE' => 'R',
                ],
                'R4'
            ),
            409
        );
    }

    public function testAlreadyRectificativeSourceFailsClosed(): void
    {
        foreach (['R1', 'R2', 'R3', 'R4', 'R5'] as $sourceType) {
            Assert::throws(
                SifException::class,
                fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                    ['TIPUS_FACTURA' => $sourceType],
                    $sourceType === 'R5' ? 'R5' : 'R4'
                ),
                409
            );
        }
    }

    public function testF3SourceIsOutsideDeclaredScope(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F3'],
                'R4'
            ),
            409
        );
    }

    public function testOrdinaryInvoiceAllowsR1ToR4(): void
    {
        foreach (['R1', 'R2', 'R3', 'R4'] as $type) {
            (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F1'],
                $type
            );
        }
    }
}
