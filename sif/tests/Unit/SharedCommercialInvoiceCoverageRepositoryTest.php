<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository;
use Prisma\Sif\Tests\Support\Assert;

final class SharedCommercialInvoiceCoverageRepositoryTest
{
    public function testCannotReadUnlockedSharedFiscalGraph(): void
    {
        $db = new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool { return false; }
        };
        Assert::throws(\RuntimeException::class, fn () =>
            (new SharedCommercialInvoiceCoverageRepository())->lockCoverage(
                $db, '11111111-1111-4111-8111-111111111111'
            ));
    }

    public function testRejectsInvalidOperationBeforeSql(): void
    {
        $db = new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool { return true; }
        };
        Assert::throws(SifException::class, fn () =>
            (new SharedCommercialInvoiceCoverageRepository())->lockCoverage(
                $db, 'not-a-uuid'
            ), 422);
    }
}
