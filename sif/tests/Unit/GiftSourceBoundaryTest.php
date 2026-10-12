<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Service\GiftPurchaseCommercialStager;
use Prisma\Sif\Service\LegacyGiftInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class GiftSourceBoundaryTest
{
    public function testExactLegacyGiftAmountsAreCanonical(): void
    {
        foreach (['120', '120.5', '120.50', '000120.50'] as $amount) {
            $gift = (new LegacyGiftSnapshotRepository())->loadById(
                new GiftSourceBoundarySpyPdo(['ID' => 77, 'IMPORT' => $amount]), 77
            );
            Assert::same($amount === '120' ? '120.00' : '120.50', $gift['gift']['IMPORT']);
        }
    }

    public function testSourceRejectsExtraPrecisionInsteadOfRounding(): void
    {
        foreach (['120.004', '120.000', '1e2', '12,00', 120.004] as $amount) {
            Assert::throws(SifException::class, function () use ($amount): void {
                (new LegacyGiftSnapshotRepository())->loadById(
                    new GiftSourceBoundarySpyPdo(['ID' => 77, 'IMPORT' => $amount]), 77
                );
            }, 422);
            Assert::throws(SifException::class, function () use ($amount): void {
                (new GiftPurchaseCommercialStager(new UuidGenerator()))->stage(
                    new GiftSourceBoundarySpyPdo([]),
                    ['ID' => 77, 'IMPORT' => $amount],
                    'test'
                );
            }, 422);
        }
    }

    public function testGiftInvoiceBuilderRejectsSubcentAndFloatAmounts(): void
    {
        foreach (['120.004', '120.000', '1e2', '120,00', 120.004, '-1.00', '0.00'] as $invalid) {
            Assert::throws(SifException::class, function () use ($invalid): void {
                (new LegacyGiftInvoicePayloadBuilder())->build([
                    'gift' => ['ID' => 77, 'IMPORT' => $invalid],
                ]);
            }, 422);
        }
    }

    public function testSourceRejectsNonPositiveAmounts(): void
    {
        foreach (['0', '0.00', '-1.00'] as $amount) {
            Assert::throws(SifException::class, function () use ($amount): void {
                (new LegacyGiftSnapshotRepository())->loadById(
                    new GiftSourceBoundarySpyPdo(['ID' => 77, 'IMPORT' => $amount]), 77
                );
            }, 422);
        }
    }
}

final class GiftSourceBoundarySpyPdo extends \PDO
{
    public function __construct(private array $row)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new GiftSourceBoundarySpyStatement($this->row);
    }
}

final class GiftSourceBoundarySpyStatement extends \PDOStatement
{
    public function __construct(private array $row)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->row;
    }
}
