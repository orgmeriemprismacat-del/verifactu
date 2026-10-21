<?php

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
use Prisma\Sif\Tests\Support\Assert;

/** No real connection: models PDO::ERRMODE_SILENT/EXCEPTION and verifies classification. */
final class Uc004SelectionPdoStatement extends PDOStatement
{
    public array $executedIds = [];
    public int $executeCalls = 0;

    public function __construct(public array|false $rows = [], public bool $executeOk = true, public ?string $throwAt = null)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->throwAt === 'execute') {
            throw new \PDOException('synthetic SQL execute failure');
        }
        ++$this->executeCalls;
        $this->executedIds = $params ?? [];
        return $this->executeOk;
    }

    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args)
    {
        if ($this->throwAt === 'fetch') {
            throw new \PDOException('synthetic SQL fetch failure');
        }
        return $this->rows;
    }
}

final class Uc004SelectionPdoDatabase extends PDO
{
    public string $query = '';
    public int $prepareCalls = 0;

    public function __construct(public PDOStatement|false $statement, public bool $throwPrepare = false)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->throwPrepare) {
            throw new \PDOException('synthetic SQL prepare failure');
        }
        ++$this->prepareCalls;
        $this->query = $query;
        return $this->statement;
    }
}

final class InvoiceBeforePaymentSelectionRepositoryPdoFailureTest
{
    private function load(PDO $db, array $ids = [11]): array
    {
        return (new InvoiceBeforePaymentSelectionRepository())->loadByIds($db, $ids);
    }

    public function testPrepareFalseReturns503NotFatalOr409(): void
    {
        $db = new Uc004SelectionPdoDatabase(false);
        Assert::throws(SifException::class, fn () => $this->load($db), 503);
        Assert::same(1, $db->prepareCalls);
    }

    public function testExecuteFalseReturns503NotMissingInscription(): void
    {
        $stmt = new Uc004SelectionPdoStatement([], false);
        Assert::throws(SifException::class, fn () => $this->load(new Uc004SelectionPdoDatabase($stmt)), 503);
        Assert::same(1, $stmt->executeCalls);
        Assert::same([11], $stmt->executedIds);
    }

    public function testFetchAllFalseReturns503NotMissingInscription(): void
    {
        $stmt = new Uc004SelectionPdoStatement(false);
        Assert::throws(SifException::class, fn () => $this->load(new Uc004SelectionPdoDatabase($stmt)), 503);
    }

    public function testPrepareExceptionReturns503WithoutRawPdoException(): void
    {
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(false, true)
        ), 503);
    }

    public function testExecuteExceptionReturns503WithoutRawPdoException(): void
    {
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(new Uc004SelectionPdoStatement([], true, 'execute'))
        ), 503);
    }

    public function testFetchExceptionReturns503WithoutRawPdoException(): void
    {
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(new Uc004SelectionPdoStatement([], true, 'fetch'))
        ), 503);
    }

    public function testActualMissingAndIncompleteSelectionRemain409(): void
    {
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(new Uc004SelectionPdoStatement([]))
        ), 409);
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(new Uc004SelectionPdoStatement([['ID' => '11'] ])), [11, 12]
        ), 409);
    }

    public function testValidSelectionPreservesOrderAndExactIds(): void
    {
        $stmt = new Uc004SelectionPdoStatement([['ID' => '11'], ['ID' => '12']]);
        $db = new Uc004SelectionPdoDatabase($stmt);
        Assert::same([['ID' => '11'], ['ID' => '12']], $this->load($db, [12, '00011']));
        Assert::same([11, 12], $stmt->executedIds);
        Assert::same(true, str_contains($db->query, 'FROM inscripcions AS i'));
        Assert::same(true, str_contains($db->query, 'INNER JOIN curs AS c'));
        Assert::same(false, preg_match('/\\b(INSERT|UPDATE|DELETE)\\b/i', $db->query) === 1);
    }

    public function testMalformedOrDuplicatedReturnedRowsStay409(): void
    {
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(new Uc004SelectionPdoStatement([['ID' => '11'], ['ID' => '0011']])),
            [11, 12]
        ), 409);
        Assert::throws(SifException::class, fn () => $this->load(
            new Uc004SelectionPdoDatabase(new Uc004SelectionPdoStatement([['ID' => '11.9']])),
            [11]
        ), 409);
    }
}
