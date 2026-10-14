<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RecordingRedsysJobProcessor implements RedsysJobProcessor
{
    public bool $transactionOpen = true;

    public function process(\PDO $sifDb, array $job): array
    {
        $this->transactionOpen = $sifDb->inTransaction();

        return [
            'ok' => true,
            'uuid_job' => $job['UUID_JOB'],
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
        ];
    }
}

final class OutcomeRedsysJobProcessor implements RedsysJobProcessor
{
    public function __construct(private array|\Throwable $outcome)
    {
    }

    public function process(\PDO $sifDb, array $job): array
    {
        if ($this->outcome instanceof \Throwable) {
            throw $this->outcome;
        }

        return $this->outcome;
    }
}

final class RedsysCallbackWorkerTest
{
    public function testWorkerClaimsQueuedJobOnce(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, 'ORDERWORK1');
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        $claimed = $queue->claimNext($db, 'worker-a', $now);

        Assert::same($job['UUID_JOB'], $claimed['UUID_JOB']);
        Assert::same('PROCESSING', $claimed['STATUS']);
        Assert::same(1, (int) $claimed['ATTEMPTS']);
        Assert::same(null, $queue->claimNext($db, 'worker-b', $now));
    }

    public function testRunOneProcessesClaimedJobAfterClaimCommit(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, 'ORDERWORK2');
        $processor = new RecordingRedsysJobProcessor();
        $worker = new RedsysCallbackWorker(
            new RedsysCallbackQueueRepository(new UuidGenerator()),
            $processor,
            new IncidentRepository(),
            5
        );

        $result = $worker->runOne(
            $db,
            'worker-a',
            new \DateTimeImmutable('2030-06-19 10:00:00')
        );

        Assert::same($job['UUID_JOB'], $result['uuid_job']);
        Assert::same(false, $processor->transactionOpen);
        Assert::same(false, $db->inTransaction());
    }

    public function testSuccessfulWorkerPersistsInvoiceAndPaymentResult(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERRESULT1');
        $worker = $this->workerWithOutcome([
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
            'num_visible' => 'A2026/1',
        ]);

        $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));
        $job = $db->query('SELECT * FROM redsys_callback_queue')->fetch(\PDO::FETCH_ASSOC);

        Assert::same('PROCESSED', $job['STATUS']);
        Assert::same('11111111-1111-4111-8111-111111111111', $job['UUID_FACTURA']);
        Assert::same('22222222-2222-4222-8222-222222222222', $job['UUID_PAYMENT']);
    }

    public function testIncompleteSuccessfulResultBecomesIncident(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERINCOMPLETE1');
        $worker = $this->workerWithOutcome([
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
        ]);

        $result = $worker->runOne(
            $db,
            'worker-a',
            new \DateTimeImmutable('2030-06-19 10:00:00')
        );
        $job = $db->query(
            'SELECT STATUS, UUID_FACTURA, UUID_PAYMENT FROM redsys_callback_queue'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('INCIDENT', $job['STATUS']);
        Assert::same(null, $job['UUID_FACTURA']);
        Assert::same(null, $job['UUID_PAYMENT']);
        Assert::same('INCIDENT', $result['status']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'REDSYS_CALLBACK'"
            )->fetchColumn()
        );
    }

    public function testFalseOrBlankTerminalResultNeverMarksProcessed(): void
    {
        $cases = [
            [
                'ok' => false,
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'uuid_payment' => '22222222-2222-4222-8222-222222222222',
            ],
            [
                'ok' => true,
                'uuid_factura' => ' ',
                'uuid_payment' => '22222222-2222-4222-8222-222222222222',
            ],
            [
                'ok' => true,
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'uuid_payment' => '',
            ],
            [
                'ok' => true,
                'uuid_factura' => 5,
                'uuid_payment' => '22222222-2222-4222-8222-222222222222',
            ],
        ];

        foreach ($cases as $index => $outcome) {
            $db = TestDatabase::fresh();
            $this->queuedJob($db, 'ORDERBADRESULT' . $index);
            $result = $this->workerWithOutcome($outcome)->runOne(
                $db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00')
            );
            $job = $db->query(
                'SELECT STATUS, UUID_FACTURA, UUID_PAYMENT FROM redsys_callback_queue'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same('INCIDENT', $result['status']);
            Assert::same('INCIDENT', $job['STATUS']);
            Assert::same(null, $job['UUID_FACTURA']);
            Assert::same(null, $job['UUID_PAYMENT']);
            Assert::same(
                1,
                (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE ESTAT = 'OPEN'")->fetchColumn()
            );
        }
    }

    public function testTechnicalFailureSchedulesRetry(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERRETRY1');
        $worker = $this->workerWithOutcome(new \PDOException('temporary connection failure'));

        $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));
        $job = $db->query('SELECT * FROM redsys_callback_queue')->fetch(\PDO::FETCH_ASSOC);

        Assert::same('RETRY', $job['STATUS']);
        Assert::same('2030-06-19 10:01:00', $job['AVAILABLE_AT']);
    }

    public function testFunctionalConflictBecomesIncidentWithoutRetry(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERINCIDENT1');
        $worker = $this->workerWithOutcome(SifException::conflict('amount mismatch'));

        $result = $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));
        $job = $db->query('SELECT * FROM redsys_callback_queue')->fetch(\PDO::FETCH_ASSOC);
        $incident = $db->query('SELECT ID, UUID_INCIDENT FROM errors_verifactu WHERE ESTAT = \'OPEN\'')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same('INCIDENT', $job['STATUS']);
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE ESTAT = 'OPEN'")->fetchColumn());
        Assert::same((int) $incident['ID'], $result['incident_id']);
        Assert::same((string) $incident['UUID_INCIDENT'], $result['uuid_incident']);
        $open = $db->query(
            "SELECT INCIDENT_ID, ACTION_TYPE, NEW_STATUS, ACTOR_ID, ACTOR_ROLE
             FROM sif_incident_action WHERE ACTION_TYPE = 'OPEN'"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same((int) $incident['ID'], (int) $open['INCIDENT_ID']);
        Assert::same('OPEN', $open['NEW_STATUS']);
        Assert::same('redsys-callback-worker', $open['ACTOR_ID']);
        Assert::same('SYSTEM', $open['ACTOR_ROLE']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
    }

    public function testIncidentInsertFailureRollsBackQueueIncidentTransition(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, 'ORDERROLLBACK1');
        $fakeInvoice = '00000000-0000-4000-8000-000000000077';
        $stmt = $db->prepare('UPDATE redsys_callback_queue SET UUID_FACTURA = ? WHERE ID = ?');
        $stmt->execute([$fakeInvoice, $job['ID']]);

        $worker = $this->workerWithOutcome(SifException::conflict('amount mismatch'));

        Assert::throws(
            SifException::class,
            fn () => $worker->runOne(
                $db,
                'worker-a',
                new \DateTimeImmutable('2030-06-19 10:00:00')
            ),
            404
        );

        $after = $db->query('SELECT STATUS, UUID_FACTURA FROM redsys_callback_queue')
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSING', $after['STATUS']);
        Assert::same($fakeInvoice, $after['UUID_FACTURA']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
    }

    public function testReprocessingSameJobReusesSingleIncident(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, 'ORDERINCIDENTDEDUP1');
        $worker = $this->workerWithOutcome(SifException::conflict('amount mismatch'));

        $first = $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));

        $stmt = $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'RETRY', AVAILABLE_AT = ?, LOCKED_AT = NULL, LOCKED_BY = NULL
             WHERE ID = ?"
        );
        $stmt->execute(['2030-06-19 10:01:00', $job['ID']]);

        $second = $worker->runOne($db, 'worker-b', new \DateTimeImmutable('2030-06-19 10:01:00'));

        Assert::same($first['incident_id'], $second['incident_id']);
        Assert::same($first['uuid_incident'], $second['uuid_incident']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE IDEMPOTENCY_KEY LIKE 'REDSYS_CALLBACK|JOB:%'"
            )->fetchColumn()
        );
    }


    public function testIncidentReplayKeepsOneInitialJournal(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, 'ORDERJOURNALDEDUP1');
        $worker = $this->workerWithOutcome(SifException::conflict('amount mismatch'));

        $first = $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));
        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'RETRY', AVAILABLE_AT = ?, LOCKED_AT = NULL, LOCKED_BY = NULL
             WHERE ID = ?"
        )->execute(['2030-06-19 10:01:00', $job['ID']]);
        $second = $worker->runOne($db, 'worker-b', new \DateTimeImmutable('2030-06-19 10:01:00'));

        Assert::same($first['incident_id'], $second['incident_id']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        $action = $db->query('SELECT ACTION_TYPE, ACTOR_ROLE FROM sif_incident_action')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('OPEN', $action['ACTION_TYPE']);
        Assert::same('SYSTEM', $action['ACTOR_ROLE']);
    }

    public function testSensitiveExceptionDataIsRedactedBeforePersistence(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERREDACT1');
        $message = 'gateway rejected pan=4111111111111111 cvv=123 '
            . 'Ds_Signature=abcdef secret=topsecret standalone 4111 1111 1111 1111';
        $worker = $this->workerWithOutcome(SifException::conflict($message));

        $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));

        $lastError = (string) $db->query('SELECT LAST_ERROR FROM redsys_callback_queue')->fetchColumn();
        $details = (string) $db->query(
            "SELECT DETAILS FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'REDSYS_CALLBACK'"
        )->fetchColumn();

        foreach (['4111111111111111', '4111 1111 1111 1111', 'cvv=123', 'abcdef', 'topsecret'] as $secret) {
            if (str_contains($lastError, $secret) || str_contains($details, $secret)) {
                Assert::fail('Sensitive Redsys value persisted: ' . $secret);
            }
        }

        Assert::stringContainsString('[REDACTED]', $lastError);
        Assert::stringContainsString('[REDACTED_PAN]', $lastError);
        Assert::stringContainsString('[REDACTED]', $details);
    }

    public function testRecoversStaleProcessingLock(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERSTALE1');
        $db->exec(
            "UPDATE redsys_callback_queue
             SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = '2030-06-19 09:00:00', LOCKED_BY = 'dead-worker'"
        );
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());

        $recovered = $queue->recoverStaleLocks($db, new \DateTimeImmutable('2030-06-19 10:00:00'));
        $job = $db->query('SELECT * FROM redsys_callback_queue')->fetch(\PDO::FETCH_ASSOC);

        Assert::same(1, $recovered);
        Assert::same('RETRY', $job['STATUS']);
        Assert::same('2030-06-19 10:00:00', $job['AVAILABLE_AT']);
        Assert::same(null, $job['LOCKED_BY']);
    }

    public function testFifthTechnicalFailureBecomesIncident(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, 'ORDERMAX1');
        $db->exec("UPDATE redsys_callback_queue SET STATUS = 'RETRY', ATTEMPTS = 4");
        $worker = $this->workerWithOutcome(new \PDOException('still unavailable'));

        $worker->runOne($db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00'));
        $job = $db->query('SELECT * FROM redsys_callback_queue')->fetch(\PDO::FETCH_ASSOC);

        Assert::same(5, (int) $job['ATTEMPTS']);
        Assert::same('INCIDENT', $job['STATUS']);
    }

    public function testStaleClaimExceptionDoesNotOpenIncidentOrScheduleRetry(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, '910000000044');
        $worker = $this->workerWithOutcome(
            new StaleRedsysJobClaimException('Redsys job claim was reclaimed')
        );
        Assert::throws(
            StaleRedsysJobClaimException::class,
            fn (): ?array => $worker->runOne(
                $db, 'worker-a', new \DateTimeImmutable('2030-06-19 10:00:00')
            )
        );
        $row = $db->query('SELECT STATUS, ATTEMPTS FROM redsys_callback_queue')
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSING', $row['STATUS']);
        Assert::same(1, (int) $row['ATTEMPTS']);
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE ESTAT = 'OPEN'")->fetchColumn());
    }

    public function testMalformedWorkerInvocationDoesNotRecoverAnotherClaim(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, '910000000045');
        $db->exec(
            "UPDATE redsys_callback_queue
             SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = '2030-06-19 09:00:00', LOCKED_BY = 'active-owner'"
        );

        $worker = $this->workerWithOutcome(['ok' => true]);
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');

        Assert::throws(
            SifException::class,
            fn (): ?array => $worker->runOne($db, '   ', $now),
            422
        );
        Assert::throws(
            SifException::class,
            fn (): ?array => $worker->runOneForDsOrder($db, '910000000045', '', $now),
            422
        );
        Assert::throws(
            SifException::class,
            fn (): ?array => $worker->runOneForDsOrder($db, str_repeat('1', 41), 'worker-new', $now),
            422
        );

        $state = $db->prepare(
            'SELECT STATUS, ATTEMPTS, LOCKED_BY, LOCKED_AT FROM redsys_callback_queue WHERE UUID_JOB = ?'
        );
        $state->execute([$job['UUID_JOB']]);
        $row = $state->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSING', $row['STATUS']);
        Assert::same(1, (int) $row['ATTEMPTS']);
        Assert::same('active-owner', $row['LOCKED_BY']);
        Assert::same('2030-06-19 09:00:00', $row['LOCKED_AT']);
    }

    public function testTargetedWorkerNeverClaimsAnotherDsOrder(): void
    {
        $db = TestDatabase::fresh();
        $a = $this->queuedJob($db, '910000000041');
        $b = $this->queuedJob($db, '910000000042');

        $worker = new RedsysCallbackWorker(
            new RedsysCallbackQueueRepository(new UuidGenerator()),
            new RecordingRedsysJobProcessor(),
            new IncidentRepository(),
            5
        );
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        $result = $worker->runOneForDsOrder($db, '910000000042', 'target-worker', $now);
        Assert::same($b['UUID_JOB'], $result['uuid_job']);

        $stmt = $db->prepare('SELECT STATUS, ATTEMPTS FROM redsys_callback_queue WHERE UUID_JOB = ?');
        $stmt->execute([$a['UUID_JOB']]);
        $other = $stmt->fetch(\PDO::FETCH_ASSOC);
        Assert::same('QUEUED', $other['STATUS']);
        Assert::same(0, (int) $other['ATTEMPTS']);
        $stmt->execute([$b['UUID_JOB']]);
        $target = $stmt->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $target['STATUS']);
        Assert::same(1, (int) $target['ATTEMPTS']);
    }

    public function testTargetedWorkerMustNotClaimOrRecoverDifferentCaseDsOrder(): void
    {
        $db = TestDatabase::fresh();
        $job = $this->queuedJob($db, 'ORDERCASEUC003');
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $worker = new RedsysCallbackWorker(
            $queue,
            new RecordingRedsysJobProcessor(),
            new IncidentRepository(),
            5
        );
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        // utf8mb4_unicode_ci may match case-insensitively in the index.
        Assert::same(
            null,
            $worker->runOneForDsOrder($db, 'ordercaseuc003', 'target-worker', $now)
        );

        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_BY = 'old-worker', LOCKED_AT = '2026-01-01 00:00:00'
             WHERE UUID_JOB = ?"
        )->execute([$job['UUID_JOB']]);

        Assert::same(
            null,
            $worker->runOneForDsOrder($db, 'ordercaseuc003', 'target-worker', $now)
        );
        $stmt = $db->prepare(
            'SELECT STATUS, ATTEMPTS, LOCKED_BY FROM redsys_callback_queue WHERE UUID_JOB = ?'
        );
        $stmt->execute([$job['UUID_JOB']]);
        $unchanged = $stmt->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSING', $unchanged['STATUS']);
        Assert::same(1, (int) $unchanged['ATTEMPTS']);
        Assert::same('old-worker', $unchanged['LOCKED_BY']);

        $result = $worker->runOneForDsOrder($db, 'ORDERCASEUC003', 'target-worker', $now);
        Assert::same($job['UUID_JOB'], $result['uuid_job']);
        $stmt->execute([$job['UUID_JOB']]);
        $finished = $stmt->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $finished['STATUS']);
        Assert::same(2, (int) $finished['ATTEMPTS']);
    }

    public function testOldWorkerCannotCompleteOrRetryClaimReacquiredByAnotherWorker(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, '910000000043');
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        $original = $queue->claimByDsOrder(
            $db, '910000000043', 'worker-old', $now->modify('-1 hour')
        );
        Assert::same(1, (int) $original['ATTEMPTS']);

        $recovered = $queue->recoverStaleLockByDsOrder($db, '910000000043', $now);
        Assert::same(1, $recovered);
        $current = $queue->claimByDsOrder($db, '910000000043', 'worker-new', $now);
        Assert::same(2, (int) $current['ATTEMPTS']);

        Assert::throws(StaleRedsysJobClaimException::class, function () use ($db, $queue, $original, $now): void {
            $queue->markProcessed(
                $db, (int) $original['ID'], $this->successfulResult(), $now,
                'worker-old', (int) $original['ATTEMPTS']
            );
        });
        Assert::throws(StaleRedsysJobClaimException::class, function () use ($db, $queue, $original, $now): void {
            $queue->markRetry(
                $db, (int) $original['ID'], $now->modify('+1 minute'), 'stale',
                'worker-old', (int) $original['ATTEMPTS']
            );
        });
        Assert::throws(StaleRedsysJobClaimException::class, function () use ($db, $queue, $original): void {
            $queue->markIncident(
                $db, (int) $original['ID'], 'stale',
                'worker-old', (int) $original['ATTEMPTS']
            );
        });

        $state = $queue->findByNotificationId($db, (int) $current['NOTIFICATION_ID']);
        Assert::same('PROCESSING', $state['STATUS']);
        Assert::same('worker-new', $state['LOCKED_BY']);
        Assert::same(2, (int) $state['ATTEMPTS']);

        $queue->markProcessed(
            $db, (int) $current['ID'], $this->successfulResult(), $now,
            'worker-new', (int) $current['ATTEMPTS']
        );
        $completed = $queue->findByNotificationId($db, (int) $current['NOTIFICATION_ID']);
        Assert::same('PROCESSED', $completed['STATUS']);
    }

    public function testRepositoryRejectsIncompleteMarkProcessedEvenWhenClaimOwned(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, '910000000047');
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        $claim = $queue->claimNext($db, 'worker-valid', $now);

        foreach ([
            ['ok' => false, 'uuid_factura' => 'f', 'uuid_payment' => 'p'],
            ['ok' => true, 'uuid_factura' => 'f'],
            ['ok' => true, 'uuid_factura' => 'f', 'uuid_payment' => ''],
            ['ok' => true, 'uuid_factura' => [], 'uuid_payment' => 'p'],
        ] as $invalid) {
            Assert::throws(
                SifException::class,
                fn () => $queue->markProcessed(
                    $db, (int) $claim['ID'], $invalid, $now,
                    'worker-valid', (int) $claim['ATTEMPTS']
                ),
                409
            );
            $row = $queue->findByNotificationId($db, (int) $claim['NOTIFICATION_ID']);
            Assert::same('PROCESSING', $row['STATUS']);
            Assert::same('worker-valid', $row['LOCKED_BY']);
            Assert::same(null, $row['UUID_PAYMENT']);
        }

        $queue->markProcessed(
            $db, (int) $claim['ID'], $this->successfulResult(), $now,
            'worker-valid', (int) $claim['ATTEMPTS']
        );
        $row = $queue->findByNotificationId($db, (int) $claim['NOTIFICATION_ID']);
        Assert::same('PROCESSED', $row['STATUS']);
    }

    public function testClaimGenerationRejectsSameWorkerIdAfterRecovery(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, '910000000048');
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $now = new \DateTimeImmutable('2030-06-19 10:00:00');
        $old = $queue->claimByDsOrder(
            $db, '910000000048', 'worker-reused', $now->modify('-1 hour')
        );
        Assert::same(1, (int) $old['ATTEMPTS']);
        Assert::same(1, $queue->recoverStaleLockByDsOrder($db, '910000000048', $now));

        $fresh = $queue->claimByDsOrder($db, '910000000048', 'worker-reused', $now);
        Assert::same(2, (int) $fresh['ATTEMPTS']);
        Assert::throws(
            StaleRedsysJobClaimException::class,
            fn () => $queue->markProcessed(
                $db, (int) $old['ID'], $this->successfulResult(), $now,
                'worker-reused', (int) $old['ATTEMPTS']
            )
        );

        $row = $queue->findByNotificationId($db, (int) $fresh['NOTIFICATION_ID']);
        Assert::same('PROCESSING', $row['STATUS']);
        Assert::same(2, (int) $row['ATTEMPTS']);
        $queue->markProcessed(
            $db, (int) $fresh['ID'], $this->successfulResult(), $now,
            'worker-reused', (int) $fresh['ATTEMPTS']
        );
        $row = $queue->findByNotificationId($db, (int) $fresh['NOTIFICATION_ID']);
        Assert::same('PROCESSED', $row['STATUS']);
    }

    private function successfulResult(): array
    {
        return [
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
        ];
    }

    public function testCallbackQueuedBeforeCancellationCannotAutoSettleLater(): void
    {
        foreach (['CANCELLED', 'REVIEW'] as $blockedStatus) {
            $db = TestDatabase::fresh();
            $this->queuedJob($db, '1234LATEBLOCK');
            $db->prepare(
                'UPDATE redsys_payment_intent SET STATUS = ? WHERE DS_ORDER = ?'
            )->execute([$blockedStatus, '1234LATEBLOCK']);

            $worker = $this->workerWithOutcome([
                'ok' => true,
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'uuid_payment' => '22222222-2222-4222-8222-222222222222',
            ]);
            $result = $worker->runOne(
                $db, 'worker-revoked',
                new \DateTimeImmutable('2030-06-19 10:00:00')
            );
            Assert::same('INCIDENT', $result['status']);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        }
    }

    public function testWorkerCannotSettleOrderWithQuarantinedSignedEvidence(): void
    {
        $db = TestDatabase::fresh();
        $this->queuedJob($db, '1234QUARANT1');
        $db->prepare(
            "INSERT INTO redsys_signed_callback_evidence
             (DS_ORDER, PAYLOAD_HASH, IMPORT, RESPONSE_CODE, SIGNATURE_VERSION,
              SIGNED_PAYLOAD_JSON, STATUS)
             VALUES (?, ?, ?, ?, ?, ?, 'REVIEW_REQUIRED')"
        )->execute([
            '1234QUARANT1', str_repeat('a', 64), '80.00', '0000',
            'HMAC_SHA256_V1', '{"test":"quarantined"}',
        ]);

        $worker = $this->workerWithOutcome([
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
        ]);
        $result = $worker->runOne(
            $db, 'worker-evidence',
            new \DateTimeImmutable('2030-06-19 10:00:00')
        );
        Assert::same('INCIDENT', $result['status']);
        Assert::same('INCIDENT', $db->query(
            "SELECT STATUS FROM redsys_callback_queue LIMIT 1"
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testRedSysOrderLockSerializesAcrossIndependentConnections(): void
    {
        $db1 = TestDatabase::fresh();
        $db2 = TestDatabase::connect();
        $order = '1234LOCKCASE';
        $lock = \Prisma\Sif\Service\RedsysOrderCriticalSection::acquire($db1, $order, 0);
        try {
            $denied = false;
            try {
                \Prisma\Sif\Service\RedsysOrderCriticalSection::acquire($db2, $order, 0);
            } catch (\RuntimeException $exception) {
                $denied = $exception->getMessage() === 'REDSYS_ORDER_LOCK_UNAVAILABLE';
            }
            Assert::same(true, $denied);
        } finally {
            \Prisma\Sif\Service\RedsysOrderCriticalSection::release($db1, $lock);
        }
        $second = \Prisma\Sif\Service\RedsysOrderCriticalSection::acquire($db2, $order, 0);
        \Prisma\Sif\Service\RedsysOrderCriticalSection::release($db2, $second);
    }

    private function queuedJob(\PDO $db, string $dsOrder): array
    {
        $intent = (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => 700,
            'source_type' => 'CURS',
            'source_id' => '700',
            'expected_amount' => '80.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'inscription' => [
                    'ID' => 700,
                    'IDPAG' => 700,
                    'ANY' => 2026,
                    'MES' => '10',
                    'CURS' => 'ABC',
                    'NOM' => 'Maria',
                    'COGNOMS' => 'Exemple',
                    'DNI' => '12345678Z',
                    'A_PAGAR' => '80.00',
                ],
                'course' => ['NOM_CURS' => 'Curs de prova'],
                'payment' => ['amount' => '80.00'],
            ],
        ]);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db,
            $dsOrder,
            700,
            '80.00',
            '0000',
            true,
            ['source' => 'test'],
            'VALIDATED'
        );

        return (new RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue(
            $db,
            (int) $notification['notification_id'],
            $intent['uuid_intent']
        );
    }

    private function workerWithOutcome(array|\Throwable $outcome): RedsysCallbackWorker
    {
        return new RedsysCallbackWorker(
            new RedsysCallbackQueueRepository(new UuidGenerator()),
            new OutcomeRedsysJobProcessor($outcome),
            new IncidentRepository(),
            5
        );
    }
}
