<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\ClaimPaymentBalanceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class ConfirmedPaymentBalanceContractTest
{
    public function testInvoiceStatusSumsOnlyConfirmedMovements(): void
    {
        $pdo = new ConfirmedLedgerFakePdo();
        $repository = (new \ReflectionClass(PaymentRepository::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(PaymentRepository::class, 'sumAllocationsByMovementTypes');
        Assert::same('40.00', $method->invoke($repository, $pdo, 'invoice-1', ['CHARGE']));
        Assert::same(true, str_contains($pdo->queries[0], "pt.ESTAT = 'CONFIRMED'"));
        Assert::same(true, str_contains($pdo->queries[0], 'pt.TIPUS_MOVIMENT'));
    }

    public function testClaimBalanceCountsOnlyConfirmedPayments(): void
    {
        $pdo = new ConfirmedLedgerFakePdo();
        Assert::same('60.00', (new ClaimPaymentBalanceGuard())->assertMayCharge($pdo, 'invoice-1', '20.00'));
        Assert::same(true, str_contains($pdo->queries[1], "pt.ESTAT = 'CONFIRMED'"));
    }

    public function testClaimCannotChargeMoreThanRemainingConfirmedBalance(): void
    {
        $pdo = new ConfirmedLedgerFakePdo();
        Assert::throws(SifException::class, fn () =>
            (new ClaimPaymentBalanceGuard())->assertMayCharge($pdo, 'invoice-1', '60.01'), 409);
    }

    public function testRepositoryRejectsSubcentMoney(): void
    {
        $repository = (new \ReflectionClass(PaymentRepository::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(PaymentRepository::class, 'toCents');
        Assert::throws(SifException::class, fn () => $method->invoke($repository, '10.001'), 422);
    }

    public function testClaimRejectsSubcentMoney(): void
    {
        $method = new \ReflectionMethod(ClaimPaymentBalanceGuard::class, 'toCents');
        Assert::throws(SifException::class, fn () => $method->invoke(new ClaimPaymentBalanceGuard(), '10.001'), 422);
    }
}

/** Fake PDO validates SQL boundary only, NOT transaction isolation or MySQL behaviour. */
final class ConfirmedLedgerFakePdo extends \PDO
{
    public array $queries = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        return new ConfirmedLedgerFakeStatement(
            str_contains($query, 'SELECT TOTAL') ? '100.00' : '40.00'
        );
    }
}

final class ConfirmedLedgerFakeStatement extends \PDOStatement
{
    public function __construct(private string $amount) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed { return $this->amount; }
}
