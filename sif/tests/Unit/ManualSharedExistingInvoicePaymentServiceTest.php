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

    public function testAuditOwnedTransactionStillValidatesBeforePostingPayment(): void
    {
        $this->withConfig('test', '1', function (): void {
            $db = new ManualSharedReceiptGatePdo('sif_test', true);
            $receipt = $this->receipt();
            $receipt['amount'] = '0.001';
            Assert::throws(SifException::class, fn () =>
                $this->service()->register($db, $receipt, static fn (): array => [])
            , 422);
            // No second transaction or fiscal mutation may be started by
            // the shared service when the audit gateway owns the boundary.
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


    public function testOriginalOwnershipRemainsValidWithoutCurrentEnrollmentBalance(): void
    {
        $rows = [$this->ownershipRow(), $this->ownershipRow()];
        $rows[1]['UUID_MOVEMENT'] = '55555555-5555-4555-8555-555555555555';
        $rows[1]['OWNERSHIP_MOVEMENT'] = $rows[1]['UUID_MOVEMENT'];
        $rows[1]['FUND_OWNER_TYPE'] = 'PERSON';
        $rows[1]['FUND_OWNER_REF'] = 'STUDENT:502';
        $rows[1]['OWNERSHIP_BASIS'] = 'THIRD_PARTY';
        $this->validateOwnership($rows, 2);
    }

    public function testReplayRejectsNullOperationAndIncompleteOriginalOwnership(): void
    {
        foreach ([
            'UUID_OPERATION' => null,
            'OWNERSHIP_MOVEMENT' => null,
            'SOURCE_TYPE' => 'PACK',
            'PAYER_TYPE' => 'UNKNOWN',
            'PAYER_REF' => '',
            'FUND_OWNER_TYPE' => '',
            'FUND_OWNER_REF' => ' ',
            'EVIDENCE_REF' => null,
            'OWNERSHIP_BASIS' => 'THIRD_PARTY',
        ] as $field => $invalid) {
            $row = $this->ownershipRow();
            $row[$field] = $invalid;
            Assert::throws(SifException::class, fn () => $this->validateOwnership([$row], 1), 409);
        }
        $row = $this->ownershipRow();
        $row['FUND_OWNER_REF'] = 'OTHER:OWNER';
        Assert::throws(SifException::class, fn () => $this->validateOwnership([$row], 1), 409);
    }

    public function testReplayRejectsMissingAndDuplicateOriginalOwnershipLots(): void
    {
        $row = $this->ownershipRow();
        Assert::throws(SifException::class, fn () => $this->validateOwnership([], 1), 409);
        Assert::throws(SifException::class, fn () => $this->validateOwnership([$row], 2), 409);
        Assert::throws(SifException::class, fn () => $this->validateOwnership([$row, $row], 2), 409);
    }


    public function testReplayUsesOriginalLotsWithoutReadingMutableLifecycleBalances(): void
    {
        $db = new ManualSharedReplayReadOnlyPdo();
        $payment = [
            'UUID_PAYMENT' => ManualSharedReplayReadOnlyPdo::PAYMENT,
            'IMPORT' => '80.00', 'TIPUS_MOVIMENT' => 'CHARGE',
            'ESTAT' => 'CONFIRMED', 'METODE' => 'TRANSFERENCIA',
            'IDPAG' => 950, 'REFERENCIA_BANCARIA' => 'TEST-ACCOUNTING-001',
            'DATA_MOVIMENT' => '2026-10-12 11:00:00',
        ];
        $method = (new ReflectionClass(ManualSharedExistingInvoicePaymentService::class))
            ->getMethod('assertImmutableReplay');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $result = $method->invoke(
                $this->service(), $db, $payment, 'BANK_REFERENCE',
                'TEST-ACCOUNTING-001', '80.00', 950, 'GRUP', self::OPERATION,
                [self::INVOICE => true], '2026-10-12 11:00:00'
            );
            Assert::same([
                'ok' => true, 'idempotency_reused' => true,
                'uuid_payment' => ManualSharedReplayReadOnlyPdo::PAYMENT,
            ], $result);
        }
        Assert::same(0, $db->writes);
    }

    private function validateOwnership(array $rows, int $lotCount): void
    {
        (new ReflectionClass(ManualSharedExistingInvoicePaymentService::class))
            ->getMethod('assertOriginalOwnership')
            ->invoke($this->service(), $rows, 'GRUP', self::OPERATION, $lotCount);
    }

    private function ownershipRow(): array
    {
        return [
            'UUID_MOVEMENT' => '44444444-4444-4444-8444-444444444444',
            'OWNERSHIP_MOVEMENT' => '44444444-4444-4444-8444-444444444444',
            'UUID_OPERATION' => self::OPERATION, 'SOURCE_TYPE' => 'GRUP',
            'PAYER_TYPE' => 'ENTITY', 'PAYER_REF' => 'ENTITY:950',
            'FUND_OWNER_TYPE' => 'ENTITY', 'FUND_OWNER_REF' => 'ENTITY:950',
            'OWNERSHIP_BASIS' => 'DIRECT', 'EVIDENCE_REF' => 'ACCOUNTING:TEST-001',
        ];
    }


    public function testOrderedReceiptFirstAndSuccessiveFractionsKeepEnrollmentShares(): void
    {
        $rows = [$this->orderedCoverage(502, 102, '100.00', '0.00'),
                 $this->orderedCoverage(501, 101, '100.00', '0.00')];
        $first = $this->orderedPlan($rows, '80.00');
        Assert::same([501], array_column($first, 'id_insc'));
        Assert::same(['80.00'], array_column($first, 'amount'));
        $rows[1]['paid_before'] = '80.00';
        $second = $this->orderedPlan($rows, '120.00');
        Assert::same([501, 502], array_column($second, 'id_insc'));
        Assert::same(['20.00', '100.00'], array_column($second, 'amount'));
        Assert::same('ENTITY:950', $second[0]['owner_ref']);
        Assert::same('DIRECT', $second[1]['ownership_basis']);
        Assert::same('RECEIPT|TEST', $second[1]['evidence_ref']);
    }

    public function testOrderedReceiptUsesNumericEnrollmentOrderAndExactCents(): void
    {
        $rows = [$this->orderedCoverage(10, 110, '0.02', '0.00'),
                 $this->orderedCoverage(2, 102, '0.01', '0.00')];
        $result = $this->orderedPlan($rows, '0.03');
        Assert::same([2, 10], array_column($result, 'id_insc'));
        Assert::same(['0.01', '0.02'], array_column($result, 'amount'));
        $reverse = $this->orderedPlan(array_reverse($rows), '0.03');
        Assert::same($result, $reverse);
    }

    public function testOrderedReceiptRejectsOverpaymentDuplicateOrCorruptCoverage(): void
    {
        $row = $this->orderedCoverage(501, 101, '100.00', '80.00');
        Assert::throws(SifException::class, fn () => $this->orderedPlan([$row], '20.01'), 409);
        Assert::throws(SifException::class, fn () => $this->orderedPlan([$row, $row], '20.00'), 409);
        $row['paid_before'] = '100.01';
        Assert::throws(SifException::class, fn () => $this->orderedPlan([$row], '0.01'), 409);
        Assert::throws(SifException::class, fn () => $this->orderedPlan([], '0.01'), 422);
    }

    private function orderedCoverage(int $enrollment, int $line, string $total, string $paid): array
    {
        return [
            'uuid_factura' => self::INVOICE, 'id_insc' => $enrollment,
            'invoice_line_id' => $line, 'total' => $total,
            'line_total' => $total, 'paid_before' => $paid,
        ];
    }

    private function orderedPlan(array $rows, string $amount): array
    {
        return (new ReflectionClass(ManualSharedExistingInvoicePaymentService::class))
            ->getMethod('orderedAttributions')->invoke(
                $this->service(), $rows, $amount,
                ['type' => 'ENTITY', 'ref' => 'ENTITY:950'], 'RECEIPT|TEST'
            );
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

/**
 * Read-only replay fixture that rejects derived movements and balance reads.
 * This verifies PHP control flow, not MySQL locks or lifecycle writers.
 */
final class ManualSharedReplayReadOnlyPdo extends PDO
{
    public const PAYMENT = '33333333-3333-4333-8333-333333333333';
    private const INVOICE = '11111111-1111-4111-8111-111111111111';
    public int $writes = 0;

    public function __construct()
    {
    }

    public function inTransaction(): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            ++$this->writes;
            throw new \RuntimeException('Replay attempted to write economic history');
        }
        if (str_contains($query, 'FROM payment_transaction')) {
            return new ManualSharedReplayReadOnlyStatement([
                ['IMPORT' => '80.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED'],
            ]);
        }
        if (str_contains($query, 'FROM payment_allocation')) {
            return new ManualSharedReplayReadOnlyStatement([
                ['UUID_FACTURA' => self::INVOICE, 'IMPORT_ASSIGNAT' => '80.00'],
            ]);
        }
        if (str_contains($query, 'FROM factura_linia')) {
            return new ManualSharedReplayReadOnlyStatement([
                ['UUID_FACTURA' => self::INVOICE, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '501'],
            ]);
        }
        if (str_contains($query, 'FROM enrollment_fund_movement')) {
            // Only the original lot is accepted here. A query for derived
            // lifecycle movements or current balance fails this fixture.
            if (!str_contains($query, "MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")) {
                throw new \RuntimeException('Replay included derived lifecycle movements');
            }
            if (str_contains($query, 'shared_receipt_fund_ownership')) {
                return new ManualSharedReplayReadOnlyStatement([[
                    'UUID_MOVEMENT' => '44444444-4444-4444-8444-444444444444',
                    'UUID_OPERATION' => '22222222-2222-4222-8222-222222222222',
                    'OWNERSHIP_MOVEMENT' => '44444444-4444-4444-8444-444444444444',
                    'SOURCE_TYPE' => 'GRUP', 'PAYER_TYPE' => 'ENTITY',
                    'PAYER_REF' => 'ENTITY:950', 'FUND_OWNER_TYPE' => 'ENTITY',
                    'FUND_OWNER_REF' => 'ENTITY:950', 'OWNERSHIP_BASIS' => 'DIRECT',
                    'EVIDENCE_REF' => 'ACCOUNTING:TEST-001',
                ]]);
            }
            return new ManualSharedReplayReadOnlyStatement([[
                'UUID_FACTURA' => self::INVOICE, 'ID_FACTURA_LINIA' => '101',
                'ID_INSC_DESTI' => '501', 'IMPORT' => '80.00',
            ]]);
        }
        throw new \RuntimeException('Replay read mutable balance or unexpected source');
    }
}

final class ManualSharedReplayReadOnlyStatement extends PDOStatement
{
    public function __construct(private array $rows)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $mode === PDO::FETCH_COLUMN
            ? array_column($this->rows, array_key_first($this->rows[0] ?? []))
            : $this->rows;
    }
}
