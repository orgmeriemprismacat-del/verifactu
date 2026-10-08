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

    public function testSimplifiedInvoiceRequiresR5(): void
    {
        Assert::throws(
            SifException::class,
            fn () => (new FiscalRectificationTypeCompatibility())->assertCompatible(
                ['TIPUS_FACTURA' => 'F2'],
                'R4'
            ),
            409
        );

        (new FiscalRectificationTypeCompatibility())->assertCompatible(
            ['TIPUS_FACTURA' => 'F2'],
            'R5'
        );
    }

    public function testR5LineageCanBeRectifiedAsR5(): void
    {
        (new FiscalRectificationTypeCompatibility())->assertCompatible(
            ['TIPUS_FACTURA' => 'R5'],
            'R5'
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
