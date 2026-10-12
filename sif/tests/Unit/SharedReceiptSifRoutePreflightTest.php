<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptSifRoutePreflight;
use Prisma\Sif\Tests\Support\Assert;

final class SharedReceiptSifRoutePreflightTest
{
    public function testRejectsCallWithoutActiveTransactionBeforeReadingFiscalTables(): void
    {
        $db = new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool { return false; }
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                throw new \RuntimeException('Unexpected SQL');
            }
        };
        Assert::throws(\RuntimeException::class, fn () =>
            (new SharedReceiptSifRoutePreflight())->routeLocked(
                $db,'11111111-1111-4111-8111-111111111111',20,'DSORDER1','80.00'
            ));
    }

    public function testRejectsUntrustedIdpagAndReceiptIdentityBeforeDatabaseReads(): void
    {
        $db = new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool { return true; }
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                throw new \RuntimeException('Unexpected SQL');
            }
        };
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptSifRoutePreflight())->routeLocked(
                $db,'11111111-1111-4111-8111-111111111111',0,'DSORDER1','80.00'
            ),422);
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptSifRoutePreflight())->routeLocked(
                $db,'invalid',20,'DSORDER1','80.00'
            ),422);
    }
}
