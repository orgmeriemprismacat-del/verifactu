<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptFundPersistenceService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Transaction boundaries are pure checks; MySQL row-lock and rollback/replay
 * integration still require the real SIF schema, not a test double.
 */
final class SharedReceiptFundPersistenceServiceTest
{
    private function noTransactionConnection(): \PDO
    {
        return new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool
            {
                return false;
            }
        };
    }

    private function inTransactionConnection(): \PDO
    {
        return new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool
            {
                return true;
            }
        };
    }

    public function testCannotPersistOutsidePaymentTransaction(): void
    {
        Assert::throws(\RuntimeException::class, fn () =>
            (new SharedReceiptFundPersistenceService())->persist(
                $this->noTransactionConnection(), '', '', [], [], [], ['type' => 'PERSON', 'ref' => 'x']
            )
        );
    }

    public function testRejectsNonCanonicalReceiptIdentityBeforeDatabaseIO(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptFundPersistenceService())->persist(
                $this->inTransactionConnection(), 'invalid', 'ORDER1',
                ['source_type' => 'GRUP', 'idpag' => 1, 'receipt_reference' => 'ORDER1'],
                [], [], ['type' => 'PERSON', 'ref' => 'x']
            ), 422);
    }

    public function testRejectsReceiptReferenceDifferentFromFrozenRoute(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptFundPersistenceService())->persist(
                $this->inTransactionConnection(),
                '11111111-1111-4111-8111-111111111111', 'ORDER2',
                ['source_type' => 'PACK', 'idpag' => 1, 'receipt_reference' => 'ORDER1'],
                [], [], ['type' => 'PERSON', 'ref' => 'x']
            ), 422);
    }
}
