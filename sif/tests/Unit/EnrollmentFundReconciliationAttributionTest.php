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

/** Query-specific fake: no network, hosting or production database required.
 * Keeps the physical payment, invoice allocation and enrollment lots coherent
 * with the now-current repository contract.
 */
final class ReconciliationTestPdo extends PDO
{
    public function __construct(
        private array $movements,
        private int $lineCount,
        private int $participantCount
    ) {
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        // These ordinary allocations predate the optional historical fiscal tables.
        if (str_starts_with($query, 'SELECT TABLE_NAME FROM information_schema.')) {
            return new ReconciliationTestStatement([], 'rows');
        }
        throw new \LogicException('Unexpected reconciliation query: ' . $query);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $first = $this->movements[0] ?? [];
        $movementType = (string) ($first['MOVEMENT_TYPE'] ?? 'EXTERNAL_ALLOCATION');
        $paymentType = match ($movementType) {
            'REFUND_EXIT' => 'REFUND',
            'COMPENSATION_ALLOCATION' => 'COMPENSATION',
            default => 'CHARGE',
        };
        $amount = $paymentType !== 'CHARGE'
            ? (string) ($first['IMPORT'] ?? '0.00')
            : ($this->lineCount === 1 ? '40.00' : '80.00');
        if (str_contains($query, 'FROM payment_transaction')) {
            return new ReconciliationTestStatement([[
                'UUID_PAYMENT' => (string) ($first['UUID_PAYMENT'] ?? 'payment-1'),
                'TIPUS_MOVIMENT' => $paymentType, 'ESTAT' => 'CONFIRMED',
                'IMPORT' => $amount, 'PROVIDER_REF' => 'credit-test',
            ]], 'rows');
        }
        if (str_contains($query, 'FROM payment_allocation')) {
            if (str_contains($query, 'SELECT UUID_FACTURA, IMPORT_ASSIGNAT')) {
                return new ReconciliationTestStatement([[
                    'UUID_FACTURA' => (string) ($first['UUID_FACTURA'] ?? 'invoice-group'),
                    'IMPORT_ASSIGNAT' => $amount,
                ]], 'rows');
            }
            return new ReconciliationTestStatement([$amount], 'columns');
        }
        if (str_contains($query, 'FROM enrollment_fund_movement')) {
            return new ReconciliationTestStatement($this->movements, 'lots');
        }
        if (str_contains($query, 'FROM factura_linia')) {
            $lines = [
                ['ID' => 101, 'SOURCE_TYPE' => 'INSCRIPCIO',
                 'SOURCE_ID' => 11, 'TOTAL' => $amount],
            ];
            if ($this->lineCount > 1) {
                $lines[] = [
                    'ID' => 102, 'SOURCE_TYPE' => 'INSCRIPCIO',
                    'SOURCE_ID' => 12, 'TOTAL' => '30.00',
                ];
            }
            return new ReconciliationTestStatement($lines, 'rows');
        }
        if (str_contains($query, 'FROM fact_rels')) {
            return new ReconciliationTestStatement(
                $this->participantCount === 1 ? [11] : [11, 12],
                'columns'
            );
        }
        throw new \RuntimeException('Unexpected SQL in reconciliation test: ' . $query);
    }
}

final class ReconciliationTestStatement extends PDOStatement
{
    public function __construct(
        private array $rows,
        private string $kind
    ) {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->kind === 'lots') {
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

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
}
