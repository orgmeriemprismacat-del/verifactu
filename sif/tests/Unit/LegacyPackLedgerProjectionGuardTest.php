<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyPackLedgerProjectionGuard;
use Prisma\Sif\Tests\Support\Assert;

final class LegacyPackLedgerProjectionGuardTest
{
    public function testCompletePackWithTwoOriginalEnrollmentLots(): void
    {
        $db = new LegacyPackLedgerPdo();
        $result = (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [20, 10]);
        Assert::same(700, $result['idpag']);
        Assert::same([10 => 6000, 20 => 4000], $result['paid_by_enrollment']);
    }

    public function testRejectsPartialOriginalFundLots(): void
    {
        $db = new LegacyPackLedgerPdo();
        array_pop($db->lots);
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [10, 20]);
        });
    }

    public function testRejectsOrphanConfirmedRefundWithoutAllocation(): void
    {
        $db = new LegacyPackLedgerPdo();
        $db->confirmedPayments[] = [
            'UUID_PAYMENT' => 'REF-1', 'TIPUS_MOVIMENT' => 'REFUND', 'ESTAT' => 'CONFIRMED'
        ];
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [10, 20]);
        });
    }

    public function testRejectsRefundAllocatedToInvoice(): void
    {
        $db = new LegacyPackLedgerPdo();
        $db->allocations[0]['TIPUS_MOVIMENT'] = 'REFUND';
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [10, 20]);
        });
    }

    public function testRejectsForeignInvoiceLineOwner(): void
    {
        $db = new LegacyPackLedgerPdo();
        $db->lots[0]['ID_INSC_DESTI'] = 999;
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [10, 20]);
        });
    }

    public function testRejectsOpenSifTransaction(): void
    {
        $db = new LegacyPackLedgerPdo();
        $db->activeTransaction = true;
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [10, 20]);
        });
    }

    public function testRejectsOriginalInvoiceRectification(): void
    {
        $db = new LegacyPackLedgerPdo();
        $db->rectified = true;
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyPackLedgerProjectionGuard())->verify($db, 'F1-123', 'PAY-1', [10, 20]);
        });
    }
}

final class LegacyPackLedgerPdo extends \PDO
{
    public bool $activeTransaction = false;
    public bool $rectified = false;
    public array $lines = [
        ['ID' => 501, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'TOTAL' => '60.00'],
        ['ID' => 502, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 20, 'TOTAL' => '40.00'],
    ];
    public array $allocations = [
        ['UUID_PAYMENT' => 'PAY-1', 'IMPORT_ASSIGNAT' => '100.00', 'RECEIPT_AMOUNT' => '100.00',
         'GLOBAL_ALLOCATED' => '100.00', 'IDPAG' => 700, 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED'],
    ];
    public array $confirmedPayments = [
        ['UUID_PAYMENT' => 'PAY-1', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED'],
    ];
    public array $lots = [
        ['UUID_PAYMENT' => 'PAY-1', 'UUID_FACTURA' => 'F1-123', 'ID_FACTURA_LINIA' => 501,
         'ID_INSC_DESTI' => 10, 'ID_INSC_ORIGEN' => null, 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '60.00'],
        ['UUID_PAYMENT' => 'PAY-1', 'UUID_FACTURA' => 'F1-123', 'ID_FACTURA_LINIA' => 502,
         'ID_INSC_DESTI' => 20, 'ID_INSC_ORIGEN' => null, 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '40.00'],
    ];

    public function __construct() {}
    public function inTransaction(): bool { return $this->activeTransaction; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (str_contains($query, 'FROM factura_rectificacio')) {
            return new LegacyPackLedgerStatement([], $this->rectified ? 1 : false);
        }
        if (str_contains($query, 'FROM factura_linia')) {
            return new LegacyPackLedgerStatement($this->lines);
        }
        if (str_contains($query, 'FROM factura WHERE')) {
            return new LegacyPackLedgerStatement([[
                'TOTAL' => '100.00', 'TIPUS_SERIE' => 'A',
                'TIPUS_FACTURA' => 'F1', 'ESTAT_FACTURA' => 'ISSUED'
            ]]);
        }
        if (str_contains($query, 'FROM payment_allocation pa')) {
            return new LegacyPackLedgerStatement($this->allocations);
        }
        if (str_contains($query, 'FROM payment_transaction WHERE')) {
            return new LegacyPackLedgerStatement($this->confirmedPayments);
        }
        if (str_contains($query, 'FROM enrollment_fund_movement')) {
            return new LegacyPackLedgerStatement($this->lots);
        }
        throw new \RuntimeException('Unexpected fake SIF query: ' . $query);
    }
}

final class LegacyPackLedgerStatement extends \PDOStatement
{
    public function __construct(private array $rows, private mixed $scalar = false) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?: false;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return $this->scalar; }
}
