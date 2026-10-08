<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalCorrectionSourceGuardTest
{
    public function testAcceptsCoherentAltaSource(): void
    {
        (new FiscalCorrectionSourceGuard())->assertUsable(
            ['ESTAT_AEAT' => 'ACCEPTED'],
            ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'ACCEPTED']
        );

        Assert::same(true, true);
    }

    public function testRejectsHistoricalNoVerifactuSource(): void
    {
        Assert::throws(
            SifException::class,
            static fn () => (new FiscalCorrectionSourceGuard())->assertUsable(
                [
                    'ESTAT_FACTURA' => 'HISTORICAL',
                    'ESTAT_AEAT' => 'NO_VERIFACTU',
                ],
                [
                    'TIPUS_REGISTRE' => 'ALTA',
                    'ESTAT_AEAT' => 'NO_VERIFACTU',
                ]
            ),
            409
        );
    }

    public function testRejectsRejectedSourceAsSubsanationCase(): void
    {
        Assert::throws(
            SifException::class,
            static fn () => (new FiscalCorrectionSourceGuard())->assertUsable(
                ['ESTAT_AEAT' => 'REJECTED'],
                ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'REJECTED']
            ),
            409
        );
    }

    public function testRejectsAeatStateDivergence(): void
    {
        Assert::throws(
            SifException::class,
            static fn () => (new FiscalCorrectionSourceGuard())->assertUsable(
                ['ESTAT_AEAT' => 'ACCEPTED'],
                ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'PENDING']
            ),
            409
        );
    }

    public function testRejectsLatestFiscalRecordThatIsNotAlta(): void
    {
        Assert::throws(
            SifException::class,
            static fn () => (new FiscalCorrectionSourceGuard())->assertUsable(
                ['ESTAT_AEAT' => 'ACCEPTED'],
                ['TIPUS_REGISTRE' => 'ANULACION', 'ESTAT_AEAT' => 'ACCEPTED']
            ),
            409
        );
    }
}
