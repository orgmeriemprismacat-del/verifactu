<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Tests\Support\Assert;

/**
 * PDO type stub, deliberately not connected to any database.
 * Invalid results must be rejected before the repository touches PDO.
 */
final class Uc003UnconnectedPdo extends \PDO
{
    public function __construct()
    {
    }
}

/**
 * Rejected lease simulation: prepares the real SQL but reports zero updated rows.
 * This does not emulate MySQL locking or run concurrent transactions.
 */
final class Uc003ZeroRowStatement extends \PDOStatement
{
    public function __construct(private Uc003ZeroRowPdo $owner)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->owner->lastParams = $params ?? [];
        return true;
    }

    public function rowCount(): int
    {
        return 0;
    }
}

final class Uc003ZeroRowPdo extends \PDO
{
    public string $lastSql = '';
    public array $lastParams = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->lastSql = $query;
        return new Uc003ZeroRowStatement($this);
    }
}

/**
 * Simulates a selected queue row followed by a conditional claim UPDATE that
 * affects zero rows. It never connects to a database and cannot test locking.
 */
final class Uc003LostClaimStatement extends \PDOStatement
{
    public function __construct(private Uc003LostClaimPdo $owner, private string $sql)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->owner->lastParams = $params ?? [];
        if (str_contains($this->sql, "SET STATUS = 'PROCESSED'")) {
            $this->owner->lastTerminalParams = $params ?? [];
        }
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return str_contains($this->sql, 'SELECT q.*')
            ? ['ID' => 17, 'ATTEMPTS' => 0, 'STATUS' => 'QUEUED', 'DS_ORDER' => 'ORDER1']
            : false;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'GET_LOCK(')
            || str_contains($this->sql, 'RELEASE_LOCK(')
            || str_contains($this->sql, 'SELECT 1 FROM redsys_callback_queue')) {
            return 1;
        }
        throw new \RuntimeException('Unexpected scalar query in claim fixture');
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'SELECT DISTINCT n.DS_ORDER')
            || str_contains($this->sql, 'FROM redsys_signed_callback_evidence')) {
            return [];
        }
        throw new \RuntimeException('Unexpected list query in claim fixture');
    }

    public function rowCount(): int
    {
        return $this->owner->updateCount;
    }
}

final class Uc003LostClaimPdo extends \PDO
{
    public int $updateCount = 0;
    public bool $open = false;
    public bool $rolledBack = false;
    public int $commits = 0;
    public string $lastSql = '';
    public array $lastParams = [];
    public string $lastTerminalSql = '';
    public array $lastTerminalParams = [];

    public function __construct()
    {
    }

    public function beginTransaction(): bool
    {
        $this->open = true;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->open;
    }

    public function commit(): bool
    {
        $this->open = false;
        ++$this->commits;
        return true;
    }

    public function rollBack(): bool
    {
        $this->open = false;
        $this->rolledBack = true;
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->lastSql = $query;
        if (str_contains($query, "SET STATUS = 'PROCESSED'")) {
            $this->lastTerminalSql = $query;
        }
        return new Uc003LostClaimStatement($this, $query);
    }
}

/**
 * Processor spy: verifies that acquiring the queue claim precedes any
 * business/fiscal side effects. No DB or Redsys requests are performed.
 */
final class Uc003CountingProcessor implements RedsysJobProcessor
{
    public int $calls = 0;

    public function __construct(private array $extraResult = []) {}

    public function process(\PDO $sifDb, array $job): array
    {
        ++$this->calls;
        return $this->extraResult + [
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
        ];
    }
}

final class RedsysCallbackGuardUnitTest
{
    public function testWorkerResultGuardAcceptsCommittedInvoiceAndPayment(): void
    {
        [$worker, $method] = $this->workerGuard();

        Assert::same(null, $method->invoke($worker, $this->completedResult()));
    }

    public function testWorkerResultGuardRejectsIncompleteOrUnsuccessfulPayloads(): void
    {
        [$worker, $method] = $this->workerGuard();

        foreach ($this->invalidResults() as $result) {
            Assert::throws(
                SifException::class,
                static fn () => $method->invoke($worker, $result),
                409
            );
        }
    }

    public function testRepositoryGuardRejectsInvalidResultsWithoutDatabaseAccess(): void
    {
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $unconnectedDb = new Uc003UnconnectedPdo();
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        foreach ($this->invalidResults() as $result) {
            Assert::throws(
                SifException::class,
                static fn () => $queue->markProcessed(
                    $unconnectedDb,
                    1,
                    $result,
                    $now,
                    'unit-worker',
                    1
                ),
                409
            );
        }
    }

    public function testWorkerRejectsMalformedInvocationBeforeQueueAccess(): void
    {
        [$worker] = $this->workerGuard();
        $unconnectedDb = new Uc003UnconnectedPdo();
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        Assert::throws(
            SifException::class,
            static fn () => $worker->runOne($unconnectedDb, ' ', $now),
            422
        );
        Assert::throws(
            SifException::class,
            static fn () => $worker->runOneForDsOrder($unconnectedDb, '', 'valid', $now),
            422
        );
        Assert::throws(
            SifException::class,
            static fn () => $worker->runOneForDsOrder($unconnectedDb, 'ORDER1', '', $now),
            422
        );
        Assert::throws(
            SifException::class,
            static fn () => $worker->runOneForDsOrder($unconnectedDb, str_repeat('9', 41), 'valid', $now),
            422
        );
    }

    public function testQueueRejectsMissingWorkerIdentityBeforeAcquiringClaim(): void
    {
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $unconnectedDb = new Uc003UnconnectedPdo();

        Assert::throws(
            SifException::class,
            static fn () => $queue->claimNext(
                $unconnectedDb, '   ', new \DateTimeImmutable('2030-06-19 10:00:00')
            ),
            422
        );
    }

    public function testClaimNextAndTargetedClaimRejectUncommittedLease(): void
    {
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        foreach (['general', 'targeted'] as $mode) {
            $db = new Uc003LostClaimPdo();
            Assert::throws(
                SifException::class,
                static fn () => $mode === 'general'
                    ? $queue->claimNext($db, 'worker-a', $now)
                    : $queue->claimByDsOrder($db, 'ORDER1', 'worker-a', $now),
                409
            );
            Assert::same(true, $db->rolledBack);
            Assert::same(false, $db->open);
            Assert::same(0, $db->commits);
            Assert::stringContainsString("AND STATUS IN ('QUEUED', 'RETRY')", $db->lastSql);
            Assert::same(['2030-06-19 10:00:00', 'worker-a', 17], $db->lastParams);
        }
    }

    public function testClaimNextAndTargetedClaimCommitOwnedLease(): void
    {
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        foreach (['general', 'targeted'] as $mode) {
            $db = new Uc003LostClaimPdo();
            $db->updateCount = 1;
            $job = $mode === 'general'
                ? $queue->claimNext($db, 'worker-a', $now)
                : $queue->claimByDsOrder($db, 'ORDER1', 'worker-a', $now);

            Assert::same('PROCESSING', $job['STATUS']);
            Assert::same(1, $job['ATTEMPTS']);
            Assert::same('worker-a', $job['LOCKED_BY']);
            Assert::same('2030-06-19 10:00:00', $job['LOCKED_AT']);
            Assert::same(1, $db->commits);
            Assert::same(false, $db->rolledBack);
            Assert::same(false, $db->open);
            Assert::same(['2030-06-19 10:00:00', 'worker-a', 17], $db->lastParams);
        }
    }

    public function testWorkerNeverProcessesLostClaim(): void
    {
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        foreach (['general', 'targeted'] as $mode) {
            $db = new Uc003LostClaimPdo();
            $processor = new Uc003CountingProcessor();
            $worker = new RedsysCallbackWorker(
                new RedsysCallbackQueueRepository(new UuidGenerator()),
                $processor,
                new IncidentRepository(),
                5
            );

            Assert::throws(
                SifException::class,
                static fn () => $mode === 'general'
                    ? $worker->runOne($db, 'worker-a', $now)
                    : $worker->runOneForDsOrder($db, 'ORDER1', 'worker-a', $now),
                409
            );
            Assert::same(0, $processor->calls);
            Assert::same(true, $db->rolledBack);
            Assert::same(0, $db->commits);
            Assert::same(false, $db->open);
        }
    }

    public function testWorkerProcessesOnlyAfterCommittedClaim(): void
    {
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        foreach (['general', 'targeted'] as $mode) {
            $db = new Uc003LostClaimPdo();
            $db->updateCount = 1;
            $processor = new Uc003CountingProcessor();
            $worker = new RedsysCallbackWorker(
                new RedsysCallbackQueueRepository(new UuidGenerator()),
                $processor,
                new IncidentRepository(),
                5
            );

            $result = $mode === 'general'
                ? $worker->runOne($db, 'worker-a', $now)
                : $worker->runOneForDsOrder($db, 'ORDER1', 'worker-a', $now);
            Assert::same(true, $result['ok']);
            Assert::same(1, $processor->calls);
            Assert::same(1, $db->commits);
            Assert::same(false, $db->rolledBack);
            Assert::same(false, $db->open);
            Assert::stringContainsString(
                "AND STATUS = 'PROCESSING' AND LOCKED_BY = ? AND ATTEMPTS = ?",
                $db->lastTerminalSql
            );
            Assert::same([17, 'worker-a', 1], array_slice($db->lastTerminalParams, -3));
        }
    }

    public function testWorkerSeparatesFiscalProjectionFromQueueStatus(): void
    {
        // Real worker + queue + CLI classifier; only PDO and settlement are doubles.
        // InvoiceService and the shared bridge both use this fiscal status shape.
        foreach ([
            ['invoice' => 'ISSUED', 'payment' => 'PAID', 'aeat' => 'PENDING'],
            ['invoice' => 'ISSUED', 'payment' => 'PARTIAL', 'aeat' => 'ACCEPTED',
                'fiscal_queue' => 'DONE', 'document' => 'READY',
                'document_type' => 'PDF', 'pdf' => 'READY'],
        ] as $fiscalStatus) {
            $db = new Uc003LostClaimPdo();
            $db->updateCount = 1;
            $processor = new Uc003CountingProcessor(['status' => $fiscalStatus]);
            $worker = new RedsysCallbackWorker(
                new RedsysCallbackQueueRepository(new UuidGenerator()),
                $processor, new IncidentRepository(), 5
            );
            $result = $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));
            Assert::same('PROCESSED',
                (new \Prisma\Sif\Service\RedsysWorkerResultClassifier())->classify($result));
            Assert::same('PROCESSED', $result['status']);
            Assert::same($fiscalStatus, $result['fiscal_status']);
            Assert::same($result, json_decode($db->lastTerminalParams[0], true, 512, JSON_THROW_ON_ERROR));
            Assert::same(1, $processor->calls);
            Assert::same([17, 'worker-a', 1], array_slice($db->lastTerminalParams, -3));
        }
    }

    public function testQueueRejectsInvalidTargetedClaimBeforeDatabaseAccess(): void
    {
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $unconnectedDb = new Uc003UnconnectedPdo();
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        Assert::throws(
            SifException::class,
            static fn () => $queue->claimByDsOrder($unconnectedDb, '', 'valid', $now),
            422
        );
        Assert::throws(
            SifException::class,
            static fn () => $queue->claimByDsOrder($unconnectedDb, 'ORDER1', '', $now),
            422
        );
        Assert::throws(
            SifException::class,
            static fn () => $queue->recoverStaleLockByDsOrder($unconnectedDb, '', $now),
            422
        );
    }

    public function testRejectedLeaseFencesAllTerminalTransitionsWithoutMysql(): void
    {
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $db = new Uc003ZeroRowPdo();
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        $actions = [
            fn () => $queue->markProcessed(
                $db, 17, $this->completedResult(), $now, 'worker-original', 3
            ),
            static fn () => $queue->markRetry(
                $db, 17, $now->modify('+1 minute'), 'temporary', 'worker-original', 3
            ),
            static fn () => $queue->markIncident(
                $db, 17, 'conflict', 'worker-original', 3
            ),
        ];

        foreach ($actions as $action) {
            Assert::throws(StaleRedsysJobClaimException::class, $action);
            Assert::stringContainsString('LOCKED_BY = ? AND ATTEMPTS = ?', $db->lastSql);
            Assert::same([17, 'worker-original', 3], array_slice($db->lastParams, -3));
        }
    }

    /** @return array{0: RedsysCallbackWorker, 1: \ReflectionMethod} */
    private function workerGuard(): array
    {
        $reflection = new \ReflectionClass(RedsysCallbackWorker::class);
        /** @var RedsysCallbackWorker $worker */
        $worker = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('assertCompletedResult');

        return [$worker, $method];
    }

    private function completedResult(): array
    {
        return [
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
        ];
    }

    private function invalidResults(): array
    {
        $valid = $this->completedResult();

        return [
            [],
            ['ok' => false] + $valid,
            ['ok' => 'true'] + array_diff_key($valid, ['ok' => true]),
            ['ok' => true, 'uuid_factura' => '11111111-1111-4111-8111-111111111111'],
            ['ok' => true, 'uuid_payment' => '22222222-2222-4222-8222-222222222222'],
            array_replace($valid, ['uuid_factura' => ' ']),
            array_replace($valid, ['uuid_payment' => '']),
            array_replace($valid, ['uuid_factura' => null]),
            array_replace($valid, ['uuid_payment' => false]),
            array_replace($valid, ['uuid_factura' => 123]),
        ];
    }
}
