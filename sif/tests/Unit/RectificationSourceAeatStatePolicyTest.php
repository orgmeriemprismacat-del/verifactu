<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RectificationSourceAeatStatePolicy;
use Prisma\Sif\Tests\Support\Assert;

final class RectificationSourceAeatStatePolicyTest
{
    private function assertAccepted(string $invoiceStatus, string $recordStatus): void
    {
        (new RectificationSourceAeatStatePolicy())->assertAccepted(
            ['ESTAT_FACTURA' => 'RECTIFIED', 'ESTAT_AEAT' => $invoiceStatus],
            ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => $recordStatus]
        );
    }

    private function assertConflict(string $invoiceStatus, string $recordStatus): void
    {
        Assert::throws(
            SifException::class,
            fn () => $this->assertAccepted($invoiceStatus, $recordStatus),
            409
        );
    }

    public function testAcceptsOriginalAccepted(): void
    {
        $this->assertAccepted('ACCEPTED', 'ACCEPTED');
    }

    public function testAcceptsOriginalAcceptedWithErrors(): void
    {
        $this->assertAccepted('ACCEPTED_WITH_ERRORS', 'ACCEPTED_WITH_ERRORS');
    }

    public function testNormalizesConsistentCaseAndWhitespace(): void
    {
        $this->assertAccepted(' accepted ', 'ACCEPTED');
    }

    public function testRejectsPendingOriginal(): void
    {
        $this->assertConflict('PENDING', 'PENDING');
    }

    public function testRejectsRejectedOriginal(): void
    {
        $this->assertConflict('REJECTED', 'REJECTED');
    }

    public function testRejectsDivergentAeatStates(): void
    {
        $this->assertConflict('ACCEPTED', 'PENDING');
    }

    public function testRejectsAbsentAeatStates(): void
    {
        $this->assertConflict('', '');
    }

    public function testRejectsOnlyOneAeatStatusPresent(): void
    {
        $this->assertConflict('', 'ACCEPTED');
    }

    public function testRejectsNoVerifactuHistorical(): void
    {
        $this->assertConflict('NO_VERIFACTU', 'NO_VERIFACTU');
    }

    public function testRejectsNonAltaFiscalRecord(): void
    {
        Assert::throws(
            SifException::class,
            static fn () => (new RectificationSourceAeatStatePolicy())->assertAccepted(
                ['ESTAT_AEAT' => 'ACCEPTED'],
                ['TIPUS_REGISTRE' => 'ANULACION', 'ESTAT_AEAT' => 'ACCEPTED']
            ),
            409
        );
    }
}
