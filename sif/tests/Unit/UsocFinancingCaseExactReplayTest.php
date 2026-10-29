<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Tests\Support\Assert;

/** PDO fixtures exercise real repository branches, not MySQL durability/locks. */
final class UsocFinancingCaseExactReplayTest
{
    public function testStudentSubcentReplayRejected(): void
    {
        $this->assertConflict($this->row(), '75.001', '25.00');
    }

    public function testEntitySubcentReplayRejected(): void
    {
        $this->assertConflict($this->row(), '75.00', '25.001');
    }

    public function testExtraDecimalZeroAndExponentReplayRejected(): void
    {
        foreach (['25.000', '2.5e1'] as $amount) {
            $this->assertConflict($this->row(), '75.00', $amount);
        }
    }

    public function testMalformedFrozenAmountsRejected(): void
    {
        foreach (['STUDENT_AMOUNT', 'ENTITY_AMOUNT'] as $column) {
            foreach (['abc', '0.001', '25.000', 25.0, null] as $amount) {
                $row = $this->row();
                $row[$column] = $amount;
                $this->assertConflict($row, '75.00', '25.00');
            }
        }
    }

    public function testExactEquivalentAmountsAccepted(): void
    {
        foreach ([['75', '25'], ['75.0', '25.00'], ['75.00', '25.0']] as [$student, $entity]) {
            $this->assertSameCase($this->row(), 'student-fixture', $student, $entity);
        }
    }

    public function testStudentInvoiceIdentityStillProtected(): void
    {
        Assert::throws(SifException::class, fn () => $this->assertSameCase(
            $this->row(), 'another-student-invoice', '75.00', '25.00'
        ), 409);
    }

    public function testSameEntityReplayPreservesPaymentReviewAndCorrelation(): void
    {
        foreach ([
            ['ENTITY_PARTIAL', 'PARTIAL'],
            ['FINANCING_RECONCILED', 'PAID'],
            ['REVIEW_REQUIRED', 'PARTIAL'],
        ] as [$status, $paymentStatus]) {
            $row = $this->row();
            $row['STATUS'] = $status;
            $row['ENTITY_PAYMENT_STATUS'] = $paymentStatus;
            $db = new UsocExactReplayPdo($row);
            $result = $this->repository()->recordEntityInvoice(
                $db, 880, 800, 'student-fixture', 'entity-fixture',
                '75.00', '25.00', 'different-retry-correlation'
            );
            Assert::same($row, $result);
            Assert::same(1, count($db->queries));
        }
    }

    public function testStudentReplayRejectsChangedAmountWithoutWrites(): void
    {
        $db = new UsocExactReplayPdo($this->row());
        Assert::throws(SifException::class, fn () => $this->repository()->recordStudentInvoice(
            $db, 880, 800, 'student-fixture', '75.001', '25.00', 'retry'
        ), 409);
        Assert::same(1, count($db->queries));
    }

    public function testEntityReplayRejectsChangedAmountWithoutWrites(): void
    {
        $db = new UsocExactReplayPdo($this->row());
        Assert::throws(SifException::class, fn () => $this->repository()->recordEntityInvoice(
            $db, 880, 800, 'student-fixture', 'entity-fixture', '75.00', '25.001', 'retry'
        ), 409);
        Assert::same(1, count($db->queries));
    }

    private function row(): array
    {
        return [
            'UUID_STUDENT_INVOICE' => 'student-fixture',
            'UUID_ENTITY_INVOICE' => 'entity-fixture',
            'STUDENT_AMOUNT' => '75.00', 'ENTITY_AMOUNT' => '25.00',
            'STUDENT_PAYMENT_STATUS' => 'PAID', 'ENTITY_PAYMENT_STATUS' => 'PARTIAL',
            'STATUS' => 'ENTITY_PARTIAL', 'CORRELATION_ID' => 'original-correlation',
        ];
    }

    private function repository(): UsocFinancingCaseRepository
    {
        return (new \ReflectionClass(UsocFinancingCaseRepository::class))->newInstanceWithoutConstructor();
    }

    private function assertConflict(array $row, string $student, string $entity): void
    {
        Assert::throws(SifException::class, fn () => $this->assertSameCase(
            $row, 'student-fixture', $student, $entity
        ), 409);
    }

    private function assertSameCase(array $row, string $uuid, string $student, string $entity): void
    {
        (new \ReflectionMethod(UsocFinancingCaseRepository::class, 'assertSameStudentCase'))
            ->invoke($this->repository(), $row, $uuid, $student, $entity);
    }
}

final class UsocExactReplayPdo extends \PDO
{
    public array $queries = [];

    public function __construct(private array $row) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT * FROM usoc_financing_case WHERE ')) {
            throw new \RuntimeException('Unexpected statement: replay must not write');
        }
        $this->queries[] = $query;
        return new UsocExactReplayStatement($this->row);
    }
}

final class UsocExactReplayStatement extends \PDOStatement
{
    public function __construct(private array $row) {}

    public function execute(?array $params = null): bool { return true; }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->row;
    }
}
