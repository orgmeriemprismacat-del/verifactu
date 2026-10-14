<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RedsysGuardPdo as Uc003LostClaimPdo;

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
 * Processor spy: verifies that acquiring the queue claim precedes any
 * business/fiscal side effects. No DB or Redsys requests are performed.
 */
final class Uc003CountingProcessor implements RedsysJobProcessor
{
    public int $calls = 0;

    public function process(\PDO $sifDb, array $job): array
    {
        Assert::same(true, $sifDb instanceof Uc003LostClaimPdo);
        $sifDb->assertProcessingBoundary();
        $sifDb->events[] = 'processor';
        ++$this->calls;
        return [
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
        foreach (['A', 'ABC', 'ORDER-1', 'ORD ER1', "ORD\0ER1", 'ORDÉR1'] as $order) {
            Assert::throws(SifException::class,
                static fn () => $worker->runOneForDsOrder($unconnectedDb, $order, 'valid', $now),
                422);
        }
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
            $worker = $this->workerForProcessor($processor);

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
            $worker = $this->workerForProcessor($processor);

            $result = $mode === 'general'
                ? $worker->runOne($db, 'worker-a', $now)
                : $worker->runOneForDsOrder($db, 'ORDER1', 'worker-a', $now);
            Assert::same(true, $result['ok']);
            Assert::same(1, $processor->calls);
            Assert::same(1, $db->commits);
            Assert::same(false, $db->rolledBack);
            Assert::same(false, $db->open);
            Assert::same(false, $db->orderLockHeld);
            Assert::same([
                'tx.commit', 'lock.acquire', 'guard.owner', 'guard.intent',
                'guard.evidence', 'processor', 'queue.processed', 'lock.release',
            ], array_slice($db->events, -8));
            Assert::stringContainsString(
                "AND STATUS = 'PROCESSING' AND LOCKED_BY = ? AND ATTEMPTS = ?",
                $db->lastQueueWriteSql
            );
            Assert::same([17, 'worker-a', 1], array_slice($db->lastQueueWriteParams, -3));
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
        foreach (['A', 'ABC', 'ORDER-1', 'ORD ER1', "ORD\0ER1", 'ORDÉR1', str_repeat('9', 41)] as $order) {
            Assert::throws(SifException::class,
                static fn () => $queue->claimByDsOrder($unconnectedDb, $order, 'valid', $now), 422);
            Assert::throws(SifException::class,
                static fn () => $queue->recoverStaleLockByDsOrder($unconnectedDb, $order, $now), 422);
        }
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

    public function testSupersededClaimReleasesLockWithoutCallingProcessor(): void
    {
        foreach (['general', 'targeted'] as $mode) {
            $db = new Uc003LostClaimPdo();
            $db->updateCount = 1;
            $db->ownsClaim = false;
            $processor = new Uc003CountingProcessor();
            $worker = $this->workerForProcessor($processor);
            $now = new \DateTimeImmutable('2030-06-19 10:00:00');
            Assert::throws(StaleRedsysJobClaimException::class,
                static fn () => $mode === 'general'
                    ? $worker->runOne($db, 'worker-a', $now)
                    : $worker->runOneForDsOrder($db, 'ORDER1', 'worker-a', $now));
            Assert::same(0, $processor->calls);
            Assert::same(false, $db->orderLockHeld);
            Assert::same(['tx.commit', 'lock.acquire', 'guard.owner', 'lock.release'],
                array_slice($db->events, -4));
            Assert::same(false, in_array('queue.processed', $db->events, true));
        }
    }

    private function workerForProcessor(RedsysJobProcessor $processor): RedsysCallbackWorker
    {
        [$worker] = $this->workerGuard();
        foreach (['queue' => new RedsysCallbackQueueRepository(new UuidGenerator()),
            'processor' => $processor, 'maxAttempts' => 5] as $name => $value) {
            (new \ReflectionProperty($worker, $name))->setValue($worker, $value);
        }
        // Pure success/lost-claim paths must never access an incident repository
        // or turn a test-double error into a retry. Leave these dependencies
        // uninitialized so an accidental call fails this test immediately.
        return $worker;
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
