<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentCoverageRepositoryIdTest
{
    private function origins(array $relations): array
    {
        return (new \ReflectionMethod(InvoiceBeforePaymentCoverageRepository::class, 'inscriptionOrigins'))
            ->invoke(new InvoiceBeforePaymentCoverageRepository(), $relations);
    }

    public function testAcceptsExactInscriptionOriginsInOrder(): void
    {
        Assert::same([12, 11], $this->origins([
            ['source_type' => 'INSCRIPCIO', 'source_id' => '00012', 'relation_type' => 'ORIGIN'],
            ['source_type' => 'inscripcio', 'source_id' => 11, 'relation_type' => 'origin'],
        ]));
        Assert::same([PHP_INT_MAX], $this->origins([
            ['source_type' => 'INSCRIPCIO', 'source_id' => (string) PHP_INT_MAX],
        ]));
    }

    public function testRejectsOverflowAndCoerciveSourceIds(): void
    {
        foreach (['0', 0, -1, '-1', '1.9', '1e2', '+1', '1abc', ' 1 ',
            (string) PHP_INT_MAX . '0', null, true, false, 1.0, []] as $bad) {
            Assert::throws(SifException::class, fn () => $this->origins([
                ['source_type' => 'INSCRIPCIO', 'source_id' => $bad],
            ]), 422);
        }
    }

    public function testRejectsDuplicateNormalizedOrigins(): void
    {
        Assert::throws(SifException::class, fn () => $this->origins([
            ['source_type' => 'INSCRIPCIO', 'source_id' => 71],
            ['source_type' => 'INSCRIPCIO', 'source_id' => '00071'],
        ]), 422);
    }

    public function testPreservesNonOriginFilteringAndMissingOriginFailure(): void
    {
        Assert::same([71], $this->origins([
            ['source_type' => 'CURS', 'source_id' => 999, 'relation_type' => 'ORIGIN'],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 12, 'relation_type' => 'INVOICE_PAYER'],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 71, 'relation_type' => 'ORIGIN'],
        ]));
        Assert::throws(SifException::class, fn () => $this->origins([
            ['source_type' => 'CURS', 'source_id' => 1],
        ]), 422);
    }
}
