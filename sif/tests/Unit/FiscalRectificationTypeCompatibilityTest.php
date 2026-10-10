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
                ['TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'],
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
                    ['TIPUS_FACTURA' => 'F2', 'TIPUS_SERIE' => 'A'],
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

    public function testOrdinaryInvoiceAllowsOnlyR1R3R4(): void
    {
        foreach (['R1', 'R3', 'R4'] as $type) {
            (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'],
                $type
            );
        }
    }

    public function testFullInvoiceCannotUseExcludedR2(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'],
                'R2'
            ),
            409
        );
    }

    public function testRejectsMissingSourceSeriesFailClosed(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F1'],
                'R1'
            ),
            409
        );
    }

    public function testRejectsUnknownSourceType(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F9', 'TIPUS_SERIE' => 'A'],
                'R1'
            ),
            409
        );
    }

    public function testRejectsUnknownRectificationType(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'],
                'R9'
            ),
            422
        );
    }

    public function testAcceptsCaseNormalizedSourceMetadata(): void
    {
        (new FiscalRectificationTypeCompatibility())->assertCompatible(
            ['TIPUS_FACTURA' => ' f1 ', 'TIPUS_SERIE' => ' a '],
            ' r1 '
        );
    }
}
