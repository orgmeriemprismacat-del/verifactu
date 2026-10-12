<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedSifReceiptRoutePreparationService;
use Prisma\Sif\Tests\Support\Assert;

final class SharedSifReceiptRoutePreparationServiceTest
{
    private const OPERATION = '11111111-1111-4111-8111-111111111111';

    private function fake(bool $transaction): \PDO
    {
        return new class($transaction) extends \PDO {
            public function __construct(private bool $transaction) {}
            public function inTransaction(): bool { return $this->transaction; }
        };
    }

    public function testCannotRouteOutsideSifTransaction(): void
    {
        Assert::throws(\RuntimeException::class, fn () =>
            (new SharedSifReceiptRoutePreparationService())->prepare(
                $this->fake(false), self::OPERATION, 'ORDER1', 'ON_RECEIPT'
            ));
    }

    public function testRejectsUnsupportedFiscalTimingBeforeDatabaseRead(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedSifReceiptRoutePreparationService())->prepare(
                $this->fake(true), self::OPERATION, 'ORDER1', 'UNKNOWN'
            ), 422);
    }

    public function testRejectsMissingImmutableRedsysOrderBeforeDatabaseRead(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedSifReceiptRoutePreparationService())->prepare(
                $this->fake(true), self::OPERATION, '', 'PREINVOICE_REQUIRED'
            ), 422);
    }
}
