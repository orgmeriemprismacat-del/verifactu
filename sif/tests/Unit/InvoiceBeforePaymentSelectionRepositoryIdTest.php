<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentSelectionRepositoryIdTest
{
    private function normalise(array $ids): array
    {
        // Pure internal boundary: never touch a PDO connection or legacy data.
        return (new \ReflectionMethod(InvoiceBeforePaymentSelectionRepository::class, 'normaliseIds'))
            ->invoke(new InvoiceBeforePaymentSelectionRepository(), $ids);
    }

    private function parseLegacyRowId(mixed $id): int
    {
        return (new \ReflectionMethod(InvoiceBeforePaymentSelectionRepository::class, 'positiveInscriptionId'))
            ->invoke(new InvoiceBeforePaymentSelectionRepository(), $id, true);
    }

    public function testPreservesNumericLegacyTextWithoutAliasing(): void
    {
        Assert::same([1, 2, 3], $this->normalise([3, '002', ' 1 ']));
        Assert::same([11], $this->normalise(['00011']));
        Assert::same([PHP_INT_MAX], $this->normalise([(string) PHP_INT_MAX]));
    }

    public function testRejectsMalformedAndOverflowedSelectionBeforeSql(): void
    {
        foreach ([0, '0', -7, '-7', '1e2', '1.9', '1rest', true, false, 1.1,
                  [], null, (string) PHP_INT_MAX . '0'] as $bad) {
            Assert::throws(SifException::class, fn () => $this->normalise([$bad]), 422);
        }
        Assert::throws(SifException::class, fn () => $this->normalise([]), 422);
        Assert::throws(SifException::class, fn () => $this->normalise(range(1, 201)), 422);
        Assert::same(200, count($this->normalise(range(1, 200))));
    }

    public function testRejectsAliasesAndRepeatedSourceIds(): void
    {
        foreach ([[1, '001'], ['01', '1'], [2, 2]] as $ids) {
            Assert::throws(SifException::class, fn () => $this->normalise($ids), 422);
        }
    }

    public function testLegacyRowIdMustNotTruncateIntoAnotherInvoiceOrigin(): void
    {
        Assert::same(71, $this->parseLegacyRowId('00071'));
        foreach ([null, '', 0, '0', true, '71.9', '7.1e1', '71x',
                  (string) PHP_INT_MAX . '0'] as $bad) {
            Assert::throws(SifException::class, fn () => $this->parseLegacyRowId($bad), 409);
        }
    }
}
