<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Tests\Support\Assert;

final class EnrollmentFundReconciliationAttributionTest
{
    public function testGroupInstallmentReusesOnlyTheRequestedStudentsConfirmedShare(): void
    {
        $db = new ReconciliationTestPdo([
            $this->movement('lot-1', 11, 101, '50.00'),
            $this->movement('lot-2', 12, 102, '30.00'),
        ], 2, 2);

        $result = $this->funds()->reconcileExistingPaymentAttributions(
            $db, 'payment-1', 'invoice-group', 'CHARGE', 101, 11, '80.00'
        );
        Assert::same(true, $result['covered']);
        Assert::same([
            ['uuid_movement' => 'lot-1', 'id_insc' => 11, 'amount' => '50.00', 'idempotency_reused' => true],
        ], $result['movements']);

        $other = $this->funds()->reconcileExistingPaymentAttributions(
            $db, 'payment-1', 'invoice-group', 'CHARGE', 102, 12, '80.00'
        );
        Assert::same('lot-2', $other['movements'][0]['uuid_movement']);
    }

    public function testPaidInstallmentAllocatedEntirelyToAnotherParticipantIsNotDuplicated(): void
    {
        $db = new ReconciliationTestPdo([
            $this->movement('lot-2', 12, 102, '80.00'),
        ], 2, 2);
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            $db, 'payment-1', 'invoice-group', 'CHARGE', 101, 11, '80.00'
        );
        Assert::same(true, $result['covered']);
        Assert::same([], $result['movements']);
    }

    public function testMissingGroupAttributionFailsClosedRatherThanCreatingMoney(): void
    {
        $db = new ReconciliationTestPdo([], 2, 2);
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                $db, 'payment-1', 'invoice-group', 'CHARGE', 101, 11, '80.00'
            ), 409);
    }

    public function testSingleLineHistoricalInvoiceMayBeReconciled(): void
    {
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new ReconciliationTestPdo([], 1, 1),
            'payment-1', 'invoice-single', 'CHARGE', 101, 11, '40.00'
        );
        Assert::same(['covered' => false, 'movements' => []], $result);
    }

    public function testIncompleteAllocationRequiresReview(): void
    {
        $db = new ReconciliationTestPdo([
            $this->movement('lot-1', 11, 101, '30.00'),
        ], 2, 2);
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                $db, 'payment-1', 'invoice-group', 'CHARGE', 101, 11, '80.00'
            ), 409);
    }

    public function testExistingRefundAndCompensationAttributionsAreReused(): void
    {
        $refund = $this->movement('refund-lot', 11, null, '20.00', 'REFUND_EXIT');
        $refund['ID_INSC_ORIGEN'] = 11;
        $refund['ID_INSC_DESTI'] = null;
        $refund['UUID_PAYMENT'] = 'refund-1';
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new ReconciliationTestPdo([$refund], 2, 2),
            'refund-1', 'invoice-group', 'REFUND', 101, 11, '20.00'
        );
        Assert::same('refund-lot', $result['movements'][0]['uuid_movement']);

        $comp = $this->movement('credit-lot', 11, 101, '10.00', 'COMPENSATION_ALLOCATION');
        $comp['UUID_PAYMENT'] = 'credit-1';
        $result = $this->funds()->reconcileExistingPaymentAttributions(
            new ReconciliationTestPdo([$comp], 2, 2),
            'credit-1', 'invoice-group', 'COMPENSATION', 101, 11, '10.00'
        );
        Assert::same('credit-lot', $result['movements'][0]['uuid_movement']);
    }

    public function testInvalidRecordedLotsAreNotReusedAsHistoricalEvidence(): void
    {
        $invalidUuid = $this->movement('', 11, 101, '80.00');
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new ReconciliationTestPdo([$invalidUuid], 2, 2),
                'payment-1', 'invoice-group', 'CHARGE', 101, 11, '80.00'
            ), 409);

        $zero = $this->movement('zero-lot', 11, 101, '0.00');
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new ReconciliationTestPdo([$zero], 2, 2),
                'payment-1', 'invoice-group', 'CHARGE', 101, 11, '80.00'
            ), 409);
    }

    public function testFractionalCentAmountCannotBeReconciled(): void
    {
        Assert::throws(SifException::class, fn () =>
            $this->funds()->reconcileExistingPaymentAttributions(
                new ReconciliationTestPdo([], 1, 1),
                'payment-1', 'invoice-single', 'CHARGE', 101, 11, '40.001'
            ), 422);
    }

    private function funds(): EnrollmentFundMovementRepository
    {
        return new EnrollmentFundMovementRepository(new UuidGenerator());
    }

    private function movement(
        string $uuid,
        int $student,
        ?int $line,
        string $amount,
        string $type = 'EXTERNAL_ALLOCATION'
    ): array {
        return [
            'UUID_MOVEMENT' => $uuid,
            'UUID_PAYMENT' => 'payment-1',
            'UUID_FACTURA' => 'invoice-group',
            'MOVEMENT_TYPE' => $type,
            'ID_FACTURA_LINIA' => $line,
            'ID_INSC_DESTI' => $student,
            'IMPORT' => $amount,
        ];
    }
}

/** Query-specific fake: no network, hosting or production database required. */
final class ReconciliationTestPdo extends PDO
{
    public function __construct(
        private array $movements,
        private int $lineCount,
        private int $participantCount
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM enrollment_fund_movement')) {
            return new ReconciliationTestStatement($this->movements, false, true);
        }
        if (str_contains($query, 'FROM factura_linia')) {
            return new ReconciliationTestStatement([], $this->lineCount);
        }
        if (str_contains($query, 'FROM fact_rels')) {
            return new ReconciliationTestStatement([], $this->participantCount);
        }
        throw new \RuntimeException('Unexpected SQL in reconciliation test');
    }
}

final class ReconciliationTestStatement extends PDOStatement
{
    public function __construct(
        private array $rows,
        private mixed $scalar = false,
        private bool $filterMovements = false
    )
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->filterMovements) {
            $this->rows = array_values(array_filter(
                $this->rows,
                static fn (array $row): bool =>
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

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->scalar;
    }
}
