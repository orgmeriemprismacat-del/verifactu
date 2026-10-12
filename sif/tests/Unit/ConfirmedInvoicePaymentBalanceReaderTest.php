<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedInvoicePaymentBalanceReader;
use Prisma\Sif\Tests\Support\Assert;

final class ConfirmedInvoicePaymentBalanceReaderTest
{
    public function testConfirmedChargesCompensationsAndRefundsAreExact(): void
    {
        $db = new BalanceTestPdo([
            ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'50.01'],
            ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'COMPENSATION','IMPORT_ASSIGNAT'=>'20.02'],
            ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'REFUND','IMPORT_ASSIGNAT'=>'10.01'],
            ['ESTAT'=>'PENDING','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'100.00'],
            ['ESTAT'=>'REJECTED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'200.00'],
        ]);
        Assert::same('60.02', (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($db, 'invoice-1'));
        Assert::same(['invoice-1'], $db->lastParams);
    }

    public function testOneCentReceiptsNeverDisappear(): void
    {
        Assert::same('0.03', (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
            new BalanceTestPdo([
                ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'0.01'],
                ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'0.02'],
            ]), 'invoice-1'
        ));
    }

    public function testRejectedAndPendingAreNeverCounted(): void
    {
        Assert::same('0.00', (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
            new BalanceTestPdo([
                ['ESTAT'=>'PENDING','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'500.00'],
                ['ESTAT'=>'REJECTED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'300.00'],
            ]), 'invoice-1'
        ));
    }

    public function testUnknownConfirmedMovementFailsClosed(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
                new BalanceTestPdo([['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'SOMETHING','IMPORT_ASSIGNAT'=>'5.00']]),
                'invoice-1'
            ), 409);
    }

    public function testMalformedFractionalCentFailsClosed(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
                new BalanceTestPdo([['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'12.001']]),
                'invoice-1'
            ), 422);
    }

    public function testOverRefundCannotProduceArtificialZero(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
                new BalanceTestPdo([
                    ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'10.00'],
                    ['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'REFUND','IMPORT_ASSIGNAT'=>'10.01'],
                ]), 'invoice-1'
            ), 409);
    }

    public function testMissingInvoiceIdentityIsRejected(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
                new BalanceTestPdo([]), ''
            ), 422);
    }
}

final class BalanceTestPdo extends PDO
{
    public array $lastParams = [];

    public function __construct(public array $rows)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM payment_allocation')
            || !str_contains($query, 'JOIN payment_transaction')) {
            throw new \RuntimeException('Unexpected balance SQL');
        }
        return new BalanceTestStatement($this);
    }
}

final class BalanceTestStatement extends PDOStatement
{
    public function __construct(private BalanceTestPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->lastParams = $params ?? [];
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}
