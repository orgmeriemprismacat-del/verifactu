<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualSharedGlobalInvoiceScopeRepository;
use Prisma\Sif\Service\ManualSharedExistingInvoicePaymentService;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use ReflectionClass;

/**
 * Safe offline regressions prepared for later execution. No PHP/MySQL/E2E
 * validation is claimed or executed as part of the current merge task.
 */
final class ManualSharedGlobalInvoiceScopeTest
{
    private const OPERATION = '22222222-2222-4222-8222-222222222222';
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '33333333-3333-4333-8333-333333333333';

    public function testDiscoversWholeOperationAcrossSelectedAndOmittedInvoices(): void
    {
        $db = new ManualGlobalScopeReadOnlyPdo([
            $this->line(self::B, 103, 120),
            $this->line(self::A, 101, 100),
            $this->line(self::B, 102, 110),
        ]);
        $scope = (new ManualSharedGlobalInvoiceScopeRepository())->discover($db, self::OPERATION);
        Assert::same([self::A, self::B], $scope['invoices']);
        Assert::same([100, 110, 120], $scope['enrollment_ids']);
        Assert::same(0, $db->mutationCount);
    }

    public function testRejectsInvalidOrDuplicateGlobalFiscalScope(): void
    {
        foreach ([
            [],
            [$this->line(self::A, 101, 100), $this->line(self::B, 101, 110)],
            [['UUID_FACTURA' => self::A, 'LINE_ID' => 101, 'SOURCE_TYPE' => 'PAYMENT', 'SOURCE_ID' => '100']],
        ] as $rows) {
            Assert::throws(SifException::class, fn () =>
                (new ManualSharedGlobalInvoiceScopeRepository())->discover(
                    new ManualGlobalScopeReadOnlyPdo($rows), self::OPERATION
                ), 409);
        }
    }

    public function testGlobalOrderRejectsSkippedEarlierInvoiceEvenIfSubsetAmountsBalance(): void
    {
        $service = $this->service();
        $expected = [
            $this->part(self::A, 101, 100, '80.00'),
        ];
        $actual = [
            $this->part(self::B, 102, 110, '80.00'),
        ];
        $method = (new ReflectionClass(ManualSharedExistingInvoicePaymentService::class))
            ->getMethod('assertSameOrderedPartitions');
        Assert::throws(SifException::class,
            fn () => $method->invoke($service, $expected, $actual), 409);
        $method->invoke($service, $expected, $expected);
    }

    public function testGlobalOrderKeepsExactPartialAndSuccessiveAmounts(): void
    {
        $method = (new ReflectionClass(ManualSharedExistingInvoicePaymentService::class))
            ->getMethod('assertSameOrderedPartitions');
        $rows = [
            $this->part(self::A, 101, 100, '20.00'),
            $this->part(self::B, 102, 110, '100.00'),
        ];
        $method->invoke($this->service(), $rows, array_reverse($rows));
        $bad = $rows;
        $bad[0]['amount'] = '19.99';
        Assert::throws(SifException::class,
            fn () => $method->invoke($this->service(), $rows, $bad), 409);
    }

    public function testSignedOrderedEntrypointRequiresGlobalScopeBeforePaymentRegistration(): void
    {
        $root = dirname(__DIR__, 2);
        $service = (string) file_get_contents($root . '/src/Service/ManualSharedExistingInvoicePaymentService.php');
        $scope = (string) file_get_contents($root . '/src/Repository/ManualSharedGlobalInvoiceScopeRepository.php');
        foreach ([
            'ManualSharedGlobalInvoiceScopeRepository',
            'enforceGlobalOrder',
            'lockRelations($db, array_values($lockRelations))',
            'assertSameOrderedPartitions',
            'Shared manual receipt skips',
        ] as $needle) {
            Assert::stringContainsString($needle, $service);
        }
        foreach (['commercial_operation_line', 'operation_line_invoice_link',
            'factura_linia', 'LIMIT 101'] as $needle) {
            Assert::stringContainsString($needle, $scope);
        }
    }

    private function service(): ManualSharedExistingInvoicePaymentService
    {
        $payment = (new ReflectionClass(PaymentService::class))->newInstanceWithoutConstructor();
        return new ManualSharedExistingInvoicePaymentService($payment);
    }

    private function part(string $uuid, int $line, int $insc, string $amount): array
    {
        return [
            'uuid_factura' => $uuid,
            'invoice_line_id' => $line,
            'id_insc' => $insc,
            'amount' => $amount,
        ];
    }

    private function line(string $uuid, int $line, int $insc): array
    {
        return [
            'UUID_FACTURA' => $uuid,
            'LINE_ID' => $line,
            'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => (string) $insc,
        ];
    }
}

final class ManualGlobalScopeReadOnlyPdo extends PDO
{
    public int $mutationCount = 0;

    public function __construct(private array $rows) {}

    public function inTransaction(): bool { return true; }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            ++$this->mutationCount;
            throw new \LogicException('Global fiscal scope must never mutate');
        }
        return new ManualGlobalScopeReadOnlyStatement($this->rows);
    }
}

final class ManualGlobalScopeReadOnlyStatement extends PDOStatement
{
    public function __construct(private array $rows) {}

    public function execute(?array $params = null): bool { return true; }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}
