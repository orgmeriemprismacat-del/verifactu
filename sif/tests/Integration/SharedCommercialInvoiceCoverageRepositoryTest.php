<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class SharedCommercialInvoiceCoverageRepositoryTest
{
    public function testUnknownCommercialOperationCannotProduceEmptyTrustedCoverage(): void
    {
        $db = TestDatabase::fresh();
        $db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () =>
                (new SharedCommercialInvoiceCoverageRepository())->lockCoverage(
                    $db, '11111111-1111-4111-8111-111111111111'
                ), 409);
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    }
}
