<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Tests\Support\Assert;

/** Fake PDO tests for per-invoice payment conservation without production access. */
final class EnrollmentFundReconciliationAttributionTest
{
    public function testSharedInvoiceReusesOnlyExactStudentLineLots(): void
    {
        $db = new SharedFundReconciliationPdo(
            [$this->lot('lot-a', 11, 101, '50.00'), $this->lot('lot-b', 12, 102, '30.00')],
            ['50.00', '30.00']
        );
        $one = $this->funds()->reconcileExistingPaymentAttributions(
            $db, 'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
        );
        Assert::same(true, $one['covered']);
        Assert::same([[
            'uuid_movement' => 'lot-a',
            'id_insc' => 11,
            'amount' => '50.00',
            'idempotency_reused' => true,
        ]], $one['movements']);
        $two = $this->funds()->reconcileExistingPaymentAttributions(
            $db, 'pay-1', 'invoice-1', 'CHARGE', 102, 12, '80.00'
        );
        Assert::same('lot-b', $two['movements'][0]['uuid_movement']);
        Assert::same('30.00', $two['movements'][0]['amount']);
    }

    public function testInstallmentBelongingToAnotherStudentIsNotClaimed(): void
    {
        $db = new SharedFundReconciliationPdo([$this->lot('lot-b', 12, 102, '80.00')], ['80.00']);
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            $db, 'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
        );
        Assert::same([], $result['movements']);
        Assert::same(true, $result['covered']);
    }

    public function testMissingOrPartialSharedAttributionIsBlocked(): void
    {
        foreach ([[], [$this->lot('lot-a', 11, 101, '50.00')]] as $lots) {
            $db = new SharedFundReconciliationPdo($lots, ['80.00'], [
                ['ID' => 101, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 11, 'TOTAL' => '60.00'],
                ['ID' => 102, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 12, 'TOTAL' => '40.00'],
            ], [11, 12]);
            Assert::throws(SifException::class, fn () =>
                $this->funds()->reconcileExistingPaymentAttributions(
                    $db, 'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
                ), 409);
        }
    }

    public function testOverAttributionAndCallerMismatchAreBlocked(): void
    {
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new SharedFundReconciliationPdo([$this->lot('lot-a', 11, 101, '81.00')], ['80.00']),
                'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
            ), 409);
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new SharedFundReconciliationPdo([], ['80.00']),
                'pay-1', 'invoice-1', 'CHARGE', 101, 11, '79.00'
            ), 409);
    }

    public function testWrongLineForSameStudentFailsClosed(): void
    {
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new SharedFundReconciliationPdo([$this->lot('lot-a', 11, 999, '80.00')], ['80.00']),
                'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
            ), 409);
    }

    public function testSingleEnrollmentWithGrossAndDiscountCanBackfill(): void
    {
        $lines = [
            ['ID' => 101, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 11, 'TOTAL' => '100.00'],
            ['ID' => 102, 'SOURCE_TYPE' => null, 'SOURCE_ID' => null, 'TOTAL' => '-20.00'],
        ];
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new SharedFundReconciliationPdo([], ['80.00'], $lines, [11]),
            'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
        );
        Assert::same(['covered' => false, 'movements' => []], $result);
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new SharedFundReconciliationPdo([], ['80.00'], $lines, [11, 12]),
                'pay-1', 'invoice-1', 'CHARGE', 101, 11, '80.00'
            ), 409);
    }

    public function testCrossInvoicePaymentMustBalancePhysicalReceipt(): void
    {
        // This invoice owns 30 EUR but the same physical receipt covers 80 EUR
        // across invoices; a missing 10 EUR in payment_allocation is blocked.
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new SharedFundReconciliationPdo(
                    [$this->lot('lot-a', 11, 101, '30.00')],
                    ['30.00'],
                    [],
                    [],
                    ['30.00', '40.00'],
                    '80.00'
                ),
                'pay-1', 'invoice-1', 'CHARGE', 101, 11, '30.00'
            ), 409);

        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new SharedFundReconciliationPdo(
                [$this->lot('lot-a', 11, 101, '30.00')],
                ['30.00'],
                [],
                [],
                ['30.00', '50.00'],
                '80.00'
            ),
            'pay-1', 'invoice-1', 'CHARGE', 101, 11, '30.00'
        );
        Assert::same(true, $result['covered']);
    }

    public function testRefundAndCreditCompensationReuseOriginalAttribution(): void
    {
        $refund = $this->lot('refund-lot', 0, 0, '20.00', 'REFUND_EXIT');
        $refund['ID_INSC_ORIGEN'] = 11;
        $refund['ID_INSC_DESTI'] = null;
        $refund['UUID_PAYMENT'] = 'refund-1';
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new SharedFundReconciliationPdo([$refund], ['20.00']),
            'refund-1', 'invoice-1', 'REFUND', 101, 11, '20.00'
        );
        Assert::same('refund-lot', $result['movements'][0]['uuid_movement']);

        $comp = $this->lot('credit-lot', 11, 101, '15.00', 'COMPENSATION_ALLOCATION');
        $comp['UUID_PAYMENT'] = 'comp-1';
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new SharedFundReconciliationPdo([$comp], ['15.00']),
            'comp-1', 'invoice-1', 'COMPENSATION', 101, 11, '15.00'
        );
        Assert::same('credit-lot', $result['movements'][0]['uuid_movement']);
    }

    private function funds(): EnrollmentFundMovementRepository
    {
        return new EnrollmentFundMovementRepository(new UuidGenerator());
    }

    private function lot(string $uuid, int $student, int $line, string $amount, string $type = 'EXTERNAL_ALLOCATION'): array
    {
        return [
            'UUID_MOVEMENT' => $uuid,
            'UUID_PAYMENT' => 'pay-1',
            'UUID_FACTURA' => 'invoice-1',
            'MOVEMENT_TYPE' => $type,
            'ID_FACTURA_LINIA' => $line ?: null,
            'ID_INSC_ORIGEN' => null,
            'ID_INSC_DESTI' => $student ?: null,
            'IMPORT' => $amount,
        ];
    }
}

final class SharedFundReconciliationPdo extends PDO
{
    public function __construct(
        private array $lots,
        private array $amounts,
        private array $lines = [],
        private array $relations = [],
        private ?array $globalAmounts = null,
        private ?string $paymentAmount = null
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM payment_transaction')) {
            $all = $this->globalAmounts ?? $this->amounts;
            $movementType = $this->lots[0]['MOVEMENT_TYPE'] ?? 'EXTERNAL_ALLOCATION';
            $paymentType = match ($movementType) {
                'REFUND_EXIT' => 'REFUND',
                'COMPENSATION_ALLOCATION' => 'COMPENSATION',
                default => 'CHARGE',
            };
            $row = [
                'UUID_PAYMENT' => 'pay-1',
                'TIPUS_MOVIMENT' => $paymentType,
                'IMPORT' => $this->paymentAmount ?? number_format(
                    array_sum(array_map('floatval', $all)), 2, '.', ''
                ),
                'ESTAT' => 'CONFIRMED',
                'PROVIDER_REF' => null,
            ];
            return new SharedFundReconciliationStatement([$row], 'rows');
        }
        if (str_contains($query, 'FROM payment_allocation')) {
            $amounts = str_contains($query, 'AND UUID_FACTURA = ?')
                ? $this->amounts
                : ($this->globalAmounts ?? $this->amounts);
            return new SharedFundReconciliationStatement($amounts, 'columns');
        }
        if (str_contains($query, 'FROM enrollment_fund_movement')) {
            return new SharedFundReconciliationStatement($this->lots, 'lots');
        }
        if (str_contains($query, 'FROM factura_linia')) {
            return new SharedFundReconciliationStatement($this->lines, 'rows');
        }
        if (str_contains($query, 'FROM fact_rels')) {
            return new SharedFundReconciliationStatement($this->relations, 'columns');
        }
        throw new \RuntimeException('Unexpected SQL in shared payment reconciliation test');
    }
}

final class SharedFundReconciliationStatement extends PDOStatement
{
    public function __construct(private array $rows, private string $kind)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->kind === 'lots') {
            $this->rows = array_values(array_filter($this->rows, static fn (array $row): bool =>
                ($row['UUID_PAYMENT'] ?? '') === ($params[0] ?? null)
                && ($row['UUID_FACTURA'] ?? '') === ($params[1] ?? null)
                && ($row['MOVEMENT_TYPE'] ?? '') === ($params[2] ?? null)
            ));
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
}
