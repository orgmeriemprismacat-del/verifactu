<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Tests\Support\Assert;

final class EnrollmentPaymentFlowLockRepositoryTest
{
    public function testRequiresActiveTransaction(): void
    {
        $db = new Uc021LockFakePdo();
        $db->active = false;
        Assert::throws(\LogicException::class, fn() => (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, 12));
        Assert::same([], $db->calls);
    }

    public function testRejectsInvalidIdentity(): void
    {
        $db = new Uc021LockFakePdo();
        Assert::throws(SifException::class, fn() => (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, 0), 422);
        Assert::throws(SifException::class, fn() => (new EnrollmentPaymentFlowLockRepository())->lockRelations($db, [
            ['source_type' => 'INSCRIPCIO', 'source_id' => 'foo', 'relation_type' => 'ORIGIN'],
        ]), 422);
        Assert::same([], $db->calls);
    }

    public function testRequiresAtLeastOneEnrollmentOrigin(): void
    {
        $db = new Uc021LockFakePdo();
        Assert::throws(SifException::class, fn() => (new EnrollmentPaymentFlowLockRepository())->lockRelations($db, [
            ['source_type' => 'GRUP', 'source_id' => 1],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 2, 'relation_type' => 'RELATED'],
        ]), 422);
    }

    public function testAcquiresLocksInStableNumericOrder(): void
    {
        $db = new Uc021LockFakePdo();
        (new EnrollmentPaymentFlowLockRepository())->lockRelations($db, [
            ['source_type' => 'INSCRIPCIO', 'source_id' => '42'],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 8],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 42],
            ['source_type' => 'GRUP', 'source_id' => 4],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 7, 'relation_type' => 'RELATED'],
        ]);
        Assert::same([8,8,42,42], array_map(static fn(array $entry): int => (int) $entry[1][1], $db->calls));
        foreach ($db->calls as $index => $call) {
            Assert::same(['INSCRIPCIO', $index < 2 ? 8 : 42], $call[1]);
            Assert::same($index % 2 === 0, str_contains($call[0], 'INSERT IGNORE'));
            Assert::same($index % 2 !== 0, str_contains($call[0], 'FOR UPDATE'));
        }
    }

    public function testWrongLockRowFailsClosed(): void
    {
        $db=new Uc021LockFakePdo();
        $db->wrongId=1;
        Assert::throws(\RuntimeException::class,fn()=>(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,5));
        Assert::same(2,count($db->calls));
    }

    public function testMissingLockRowFailsClosed(): void
    {
        $db = new Uc021LockFakePdo();
        $db->rowFound = false;
        Assert::throws(\RuntimeException::class, fn() => (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, 5));
        Assert::same(2, count($db->calls));
    }
}

/** In-memory SQL boundary; these tests DO NOT simulate concurrent InnoDB. */
final class Uc021LockFakePdo extends \PDO
{
    public array $calls = [];
    public bool $active = true;
    public bool $rowFound = true;
    public ?int $wrongId = null;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc021LockFakeStatement($this, $query);
    }
}

final class Uc021LockFakeStatement extends \PDOStatement
{
    private ?int $selectedId = null;
    public function __construct(private Uc021LockFakePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->db->calls[] = [$this->sql, $params];
        if (str_contains($this->sql,'FOR UPDATE')) $this->selectedId=(int)($params[1]??0);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->rowFound ? ($this->db->wrongId??$this->selectedId) : false;
    }
}
