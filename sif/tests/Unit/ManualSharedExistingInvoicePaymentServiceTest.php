<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualSharedExistingInvoicePaymentService;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;
use ReflectionClass;

/** Safe negative-path regressions. No network or SQL writes. */
final class ManualSharedExistingInvoicePaymentServiceTest
{
    private const INVOICE = '11111111-1111-4111-8111-111111111111';
    private const OPERATION = '22222222-2222-4222-8222-222222222222';

    public function testRejectsProductionEvenWithExplicitFlag(): void
    {
        $this->withConfig('production', '1', function (): void {
            Assert::throws(SifException::class, fn () =>
                $this->service()->register(new ManualSharedReceiptGatePdo('factures'), [], static fn (): array => [])
            , 409);
        });
    }

    public function testRejectsPreprodDatabaseEvenWhenTestEnvIsSpoofed(): void
    {
        $this->withConfig('test', '1', function (): void {
            Assert::throws(SifException::class, fn () =>
                $this->service()->register(new ManualSharedReceiptGatePdo('sif_pre'), [], static fn (): array => [])
            , 409);
        });
    }

    public function testFeatureIsFailClosedByDefault(): void
    {
        $this->withConfig('test', null, function (): void {
            Assert::throws(SifException::class, fn () =>
                $this->service()->register(new ManualSharedReceiptGatePdo('sif_test'), [], static fn (): array => [])
            , 409);
        });
    }

    public function testMalformedAmountAndUntrustedInvoiceAreRejectedBeforeTransaction(): void
    {
        $this->withConfig('test', '1', function (): void {
            $db = new ManualSharedReceiptGatePdo('sif_test');
            foreach (['0.00', '0.001', '1e3'] as $amount) {
                $receipt = $this->receipt();
                $receipt['amount'] = $amount;
                Assert::throws(SifException::class, fn () =>
                    $this->service()->register($db, $receipt, static fn (): array => [])
                , 422);
            }
            $badDate = $this->receipt();
            $badDate['movement_date'] = '2026-02-30 09:00:00';
            Assert::throws(SifException::class, fn () =>
                $this->service()->register($db, $badDate, static fn (): array => [])
            , 422);
            $receipt = $this->receipt();
            $receipt['invoice_uuids'] = [self::INVOICE, self::INVOICE];
            Assert::throws(SifException::class, fn () =>
                $this->service()->register($db, $receipt, static fn (): array => [])
            , 409);
            Assert::same(0, $db->transactionsStarted);
        });
    }

    public function testRejectsNestedTransactionBeforePostingPayment(): void
    {
        $this->withConfig('test', '1', function (): void {
            $db = new ManualSharedReceiptGatePdo('sif_test', true);
            Assert::throws(\LogicException::class, fn () =>
                $this->service()->register($db, $this->receipt(), static fn (): array => [])
            );
            Assert::same(0, $db->transactionsStarted);
        });
    }


    public function testReplayRejectsChangedOrMissingOriginalMovementDateBeforeReadingLots(): void
    {
        $method = (new ReflectionClass(ManualSharedExistingInvoicePaymentService::class))
            ->getMethod('assertImmutableReplay');
        $receipt = $this->receipt();
        foreach (['2026-10-13 11:00:00', ''] as $storedDate) {
            $payment = [
                'UUID_PAYMENT' => '33333333-3333-4333-8333-333333333333',
                'IMPORT' => '80.00', 'TIPUS_MOVIMENT' => 'CHARGE',
                'ESTAT' => 'CONFIRMED', 'METODE' => 'TRANSFERENCIA',
                'IDPAG' => 950, 'REFERENCIA_BANCARIA' => 'TEST-ACCOUNTING-001',
                'DATA_MOVIMENT' => $storedDate,
            ];
            // No SQL is supported: a conflicting date must fail before
            // reading allocations, lots or recreating lifecycle movements.
            Assert::throws(SifException::class, fn () => $method->invoke(
                $this->service(), new ManualSharedReceiptGatePdo('sif_test'),
                $payment, 'BANK_REFERENCE', $receipt['external_receipt_id'],
                '80.00', 950, 'GRUP', self::OPERATION,
                [self::INVOICE => true], $receipt['movement_date']
            ), 409);
        }
    }

    private function service(): ManualSharedExistingInvoicePaymentService
    {
        // Dependency must not be invoked in any fail-closed test path.
        $payments = (new ReflectionClass(PaymentService::class))
            ->newInstanceWithoutConstructor();
        return new ManualSharedExistingInvoicePaymentService($payments);
    }

    private function receipt(): array
    {
        return [
            'source_type' => 'GRUP', 'uuid_operation' => self::OPERATION,
            'idpag' => 950, 'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'TEST-ACCOUNTING-001',
            'amount' => '80.00', 'movement_date' => '2026-10-12 11:00:00',
            'invoice_uuids' => [self::INVOICE],
        ];
    }

    private function withConfig(string $env, ?string $flag, callable $work): void
    {
        $beforeEnv = getenv('SIF_ENV');
        $beforeFlag = getenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED');
        try {
            putenv('SIF_ENV=' . $env);
            $flag === null
                ? putenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED')
                : putenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED=' . $flag);
            $work();
        } finally {
            $beforeEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $beforeEnv);
            $beforeFlag === false
                ? putenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED')
                : putenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED=' . $beforeFlag);
        }
    }
}

final class ManualSharedReceiptGatePdo extends PDO
{
    public int $transactionsStarted = 0;

    public function __construct(private string $database, private bool $alreadyInTransaction = false)
    {
    }

    public function inTransaction(): bool
    {
        return $this->alreadyInTransaction;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected SQL before opt-in validation');
        }
        return new ManualSharedReceiptGateStatement($this->database);
    }

    public function beginTransaction(): bool
    {
        $this->transactionsStarted++;
        $this->alreadyInTransaction = true;
        return true;
    }
}

final class ManualSharedReceiptGateStatement extends PDOStatement
{
    public function __construct(private string $database)
    {
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->database;
    }
}
