<?php

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Tests\Support\Assert;

final class Uc004PdoFailureStatement extends PDOStatement
{
    public int $calls = 0;

    public function __construct(public array|false $rows = [], public int $failAt = 0, public ?string $throwAt = null)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->throwAt === 'execute') {
            throw new \PDOException('synthetic coverage execute failure', 0);
        }
        ++$this->calls;
        return $this->calls !== $this->failAt;
    }

    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args)
    {
        if ($this->throwAt === 'fetch') {
            throw new \PDOException('synthetic coverage fetch failure', 0);
        }
        return $this->rows;
    }
}

final class Uc004PdoFailureDb extends PDO
{
    public string $lastSql = '';

    public function __construct(public PDOStatement|false $result, public bool $throwPrepare = false)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->throwPrepare) {
            throw new \PDOException('synthetic coverage prepare failure', 0);
        }
        $this->lastSql = $query;
        return $this->result;
    }
}

final class InvoiceBeforePaymentCoveragePdoFailureTest
{
    private function relations(int $count = 1): array
    {
        return array_map(
            static fn (int $id): array => [
                'source_type' => 'INSCRIPCIO',
                'relation_type' => 'ORIGIN',
                'source_id' => $id,
            ],
            range(1, $count)
        );
    }

    public function testLookupPrepareFailureIsNotAnEmptyClaimList(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())
                ->findClaims(new Uc004PdoFailureDb(false), $this->relations()), 503);
    }

    public function testLookupExecuteFailureIsNotAnEmptyClaimList(): void
    {
        $statement = new Uc004PdoFailureStatement([], 1);
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())
                ->findClaims(new Uc004PdoFailureDb($statement), $this->relations()), 503);
        Assert::same(1, $statement->calls);
    }

    public function testLookupFetchFailureIsNotAnEmptyClaimList(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())
                ->findClaims(new Uc004PdoFailureDb(new Uc004PdoFailureStatement(false)), $this->relations()), 503);
    }

    public function testThrownPrepareLookupFailureIs503(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())->findClaims(
                new Uc004PdoFailureDb(false, true), $this->relations()
            ), 503);
    }

    public function testThrownExecuteLookupFailureIs503(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())->findClaims(
                new Uc004PdoFailureDb(new Uc004PdoFailureStatement([], 0, 'execute')),
                $this->relations()
            ), 503);
    }

    public function testThrownFetchLookupFailureIs503(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())->findClaims(
                new Uc004PdoFailureDb(new Uc004PdoFailureStatement([], 0, 'fetch')),
                $this->relations()
            ), 503);
    }

    public function testClaimPdoExceptionsPropagateForIssuerDuplicateKeyPolicy(): void
    {
        // Duplicate-key exceptions must reach InvoiceService::issueInvoice
        // instead of being converted to a generic 503 by this repository.
        Assert::throws(\PDOException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())->claim(
                new Uc004PdoFailureDb(false, true), $this->relations(),
                'uuid-test', 'key-test'
            ));
        Assert::throws(\PDOException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())->claim(
                new Uc004PdoFailureDb(new Uc004PdoFailureStatement([], 0, 'execute')),
                $this->relations(), 'uuid-test', 'key-test'
            ));
    }

    public function testLegitimateEmptyLookupAndLockingRemainUnchanged(): void
    {
        $statement = new Uc004PdoFailureStatement([]);
        $database = new Uc004PdoFailureDb($statement);
        Assert::same([], (new InvoiceBeforePaymentCoverageRepository())
            ->findClaims($database, $this->relations(), true));
        Assert::same(true, str_contains($database->lastSql, 'FOR UPDATE'));
        Assert::same(1, $statement->calls);
    }

    public function testClaimPrepareAndExecuteFailuresFailClosed(): void
    {
        $service = new InvoiceBeforePaymentCoverageRepository();
        Assert::throws(SifException::class, fn () =>
            $service->claim(new Uc004PdoFailureDb(false), $this->relations(), 'test-factura', 'test-key'), 503);

        $statement = new Uc004PdoFailureStatement([], 1);
        Assert::throws(SifException::class, fn () =>
            $service->claim(new Uc004PdoFailureDb($statement), $this->relations(), 'test-factura', 'test-key'), 503);
        Assert::same(1, $statement->calls);
    }

    public function testClaimFailsIfSecondOriginIsNotPersisted(): void
    {
        $statement = new Uc004PdoFailureStatement([], 2);
        Assert::throws(SifException::class, fn () =>
            (new InvoiceBeforePaymentCoverageRepository())
                ->claim(new Uc004PdoFailureDb($statement), $this->relations(2), 'test-factura', 'test-key'), 503);
        Assert::same(2, $statement->calls);
    }

    public function testSuccessfulClaimStillUsesAllOrigins(): void
    {
        $statement = new Uc004PdoFailureStatement();
        (new InvoiceBeforePaymentCoverageRepository())
            ->claim(new Uc004PdoFailureDb($statement), $this->relations(2), 'test-factura', 'test-key');
        Assert::same(2, $statement->calls);
    }
}
