<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class IncidentOpenJournalAtomicTest
{
    public function testLegacyOpenWritesExactlyOneOpenJournalInSameOperation(): void
    {
        $db = TestDatabase::fresh();
        $result = (new IncidentRepository())->open($db, null, 'LEGACY_OPEN', 'Legacy writer');
        Assert::same(true, $result['ok']);

        $actions = $db->query(
            'SELECT ACTION_TYPE, NEW_STATUS, ACTOR_ID, ACTOR_ROLE, INCIDENT_ID
             FROM sif_incident_action'
        )->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(1, count($actions));
        Assert::same((int) $result['incident_id'], (int) $actions[0]['INCIDENT_ID']);
        Assert::same('OPEN', $actions[0]['ACTION_TYPE']);
        Assert::same('OPEN', $actions[0]['NEW_STATUS']);
        Assert::same('sif-system', $actions[0]['ACTOR_ID']);
        Assert::same('SYSTEM', $actions[0]['ACTOR_ROLE']);
    }

    public function testJournalValidationFailureRollsBackIncidentAndAction(): void
    {
        $db = TestDatabase::fresh();
        $repo = new IncidentRepository();

        Assert::throws(
            SifException::class,
            fn () => $repo->openDetailedWithJournal(
                $db,
                [
                    'type' => 'JOURNAL_FAILURE',
                    'message' => 'Rollback must be complete',
                    'idempotency_key' => 'TEST|UC008|JOURNAL|ROLLBACK',
                ],
                ['actor_id' => 'qa', 'actor_role' => str_repeat('X', 81)]
            ),
            422
        );

        Assert::same(false, $db->inTransaction());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
    }

    public function testCallerTransactionOwnsCommitAndRollback(): void
    {
        $db = TestDatabase::fresh();
        $db->beginTransaction();

        try {
            $repo = new IncidentRepository();
            $result = $repo->openDetailedWithJournal(
                $db,
                [
                    'type' => 'EXTERNAL_TRANSACTION',
                    'message' => 'Caller controls transaction',
                    'idempotency_key' => 'TEST|UC008|JOURNAL|EXTERNAL',
                ],
                ['actor_id' => 'qa', 'actor_role' => 'SYSTEM']
            );

            Assert::same(true, $db->inTransaction());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
            Assert::same(false, $result['reused']);
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
    }

    public function testSameIdempotencyKeyReusesIncidentWithoutDuplicateOpenJournal(): void
    {
        $db = TestDatabase::fresh();
        $repo = new IncidentRepository();
        $payload = [
            'type' => 'OPEN_RETRY',
            'message' => 'One incident one OPEN',
            'idempotency_key' => 'TEST|UC008|JOURNAL|REUSE',
            'reason_code' => 'RETRY_TEST',
        ];

        $one = $repo->openDetailedWithJournal($db, $payload, ['actor_id' => 'qa', 'actor_role' => 'SYSTEM']);
        $two = $repo->openDetailedWithJournal($db, $payload, ['actor_id' => 'qa', 'actor_role' => 'SYSTEM']);

        Assert::same(false, $one['reused']);
        Assert::same(true, $two['reused']);
        Assert::same($one['incident_id'], $two['incident_id']);
        Assert::same($one['uuid_incident'], $two['uuid_incident']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
    }

    public function testManagedOpenPersistsEffectiveActorAndOneOpenJournal(): void
    {
        $db = TestDatabase::fresh();
        $service = new IncidentLifecycleService(
            $db,
            new TransactionRunner($db),
            new IncidentRepository(),
            new IncidentActionRepository(),
            ['SIF_AUDITOR'],
            ['SIF_ADMIN']
        );

        $opened = $service->open(
            ['actor_id' => 'manager', 'roles' => ['SIF_ADMIN'], 'request_id' => 'uc008-managed-open'],
            [
                'type' => 'MANAGED_OPEN',
                'message' => 'Manager creation',
                'idempotency_key' => 'TEST|UC008|MANAGED|JOURNAL',
            ]
        );
        Assert::same(false, $opened['reused']);
        $row = $db->query('SELECT ACTOR_ID, ACTOR_ROLE, ACTION_TYPE FROM sif_incident_action')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('manager', $row['ACTOR_ID']);
        Assert::same('SIF_ADMIN', $row['ACTOR_ROLE']);
        Assert::same('OPEN', $row['ACTION_TYPE']);
    }
}
