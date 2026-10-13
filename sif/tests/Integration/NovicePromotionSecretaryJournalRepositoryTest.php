<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\NoviceSecretaryDecisionJournalRepository;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class NovicePromotionSecretaryJournalRepositoryTest
{
    private const REQUEST = 'test-uc111-journal-a';
    private const ACTOR = 'secretaria-test';

    public function testCreateAndReplayOnlySameActorEnrollmentAndDecision(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();

        $first = $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $repeat = $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        Assert::same('REQUESTED', $first['state']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $repeat['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM novice_secretary_decision_journal')->fetchColumn());

        foreach ([
            ['different-request', $op, 10, 1, self::ACTOR],
            [self::REQUEST, $op, 10, 2, self::ACTOR],
            [self::REQUEST, $op, 10, 1, 'other-secretary'],
        ] as $args) {
            Assert::throws(SifException::class, fn () => $repo->begin($db, ...$args), 409);
        }
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM novice_secretary_decision_journal')->fetchColumn());
    }

    public function testLegacyCheckpointRequiresCommittedLiveDecision(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);

        Assert::throws(SifException::class, fn () => $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR), 409);
        Assert::same('REQUESTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());

        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        Assert::same('LEGACY_COMMITTED', $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR)['state']);
        Assert::same('LEGACY_COMMITTED', $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR)['state']);

        Assert::throws(SifException::class, fn () => $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR), 409);
        Assert::same('LEGACY_COMMITTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());
    }

    public function testProjectedSifDecisionAndTwoRealOutboxRowsCompleteJournal(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR);

        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT', CLASSIFICATION = 'BILLABLE'");
        Assert::same('SIF_PROJECTED', $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR)['state']);
        Assert::throws(SifException::class, fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'), 409);

        $queue = new NotificationOutboxRepository(new UuidGenerator());
        $messages = (new NovicePromotionSecretaryNotificationPlan())->build(
            $op, 10, 'VALIDATED', 'student@example.test', 'secretary@example.test'
        );
        foreach ($messages as $message) {
            $queue->enqueue($db, $message);
        }
        Assert::same('OUTBOX_QUEUED', $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test')['state']);
        Assert::same('OUTBOX_QUEUED', $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test')['state']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());
        Assert::same(0, count($repo->findOpen($db)));
    }

    public function testActorCannotConfirmAnotherActorsJournal(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        Assert::throws(SifException::class, fn () => $repo->confirmLegacy($db, $db, self::REQUEST, 'stranger'), 403);
        Assert::same('REQUESTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());
    }

    public function testConflictingLegacyStatusRequiresReviewWithoutSilentReversal(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 2 WHERE ID_INSC = 10');
        Assert::throws(SifException::class, fn () => $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR), 409);

        $marked = $repo->requireManualReview($db, self::REQUEST, self::ACTOR, 'LEGACY_DECISION_CONFLICT');
        Assert::same('REVIEW_REQUIRED', $marked['state']);
        Assert::same('LEGACY_DECISION_CONFLICT', $marked['review_reason']);
        Assert::throws(SifException::class, fn () => $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR), 409);
        Assert::same(0, count($repo->findOpen($db)));
    }

    public function testSifDecisionDriftBlocksOutboxCheckpointEvenWhenMessagesExist(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR);
        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT', CLASSIFICATION = 'BILLABLE'");
        $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR);

        $queue = new NotificationOutboxRepository(new UuidGenerator());
        foreach ((new NovicePromotionSecretaryNotificationPlan())->build(
            $op, 10, 'VALIDATED', 'student@example.test', 'secretary@example.test'
        ) as $message) {
            $queue->enqueue($db, $message);
        }

        $db->exec("UPDATE discount_validation SET STATUS = 'REJECTED', VALIDATED_AT = NULL");
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'),
            409
        );
        Assert::same('SIF_PROJECTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());
    }

    public function testIdentityDriftAtEveryCheckpointBlocksWithoutSideEffects(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');

        $db->exec("UPDATE inscripcions SET DNI = 'DIFFERENT-ID' WHERE ID = 10");
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR),
            409
        );
        Assert::same('REQUESTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());

        $db->exec("UPDATE inscripcions SET DNI = '12345678Z' WHERE ID = 10");
        $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR);

        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT', CLASSIFICATION = 'BILLABLE'");

        $db->exec("UPDATE commercial_operation_party SET NIF_CIF = 'DIFFERENT-ID' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR),
            409
        );
        Assert::same('LEGACY_COMMITTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());

        $db->exec("UPDATE commercial_operation_party SET NIF_CIF = '12345678Z' WHERE UUID_OPERATION = " . $db->quote($op));
        $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR);

        $queue = new NotificationOutboxRepository(new UuidGenerator());
        foreach ((new NovicePromotionSecretaryNotificationPlan())->build(
            $op, 10, 'VALIDATED', 'student@example.test', 'secretary@example.test'
        ) as $message) {
            $queue->enqueue($db, $message);
        }

        $db->exec("UPDATE inscripcions SET DNI = 'DIFFERENT-ID' WHERE ID = 10");
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'),
            409
        );
        Assert::same('SIF_PROJECTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());

        $db->exec("UPDATE inscripcions SET DNI = '12345678Z' WHERE ID = 10");

        // The participant's PARTY_KEY must still be the subject for whom the
        // original novice decision was validated. NIF alone is insufficient.
        $db->exec("UPDATE commercial_operation_party SET PARTY_KEY = 'another-party' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'),
            409
        );
        Assert::same('SIF_PROJECTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());
        $db->exec("UPDATE commercial_operation_party SET PARTY_KEY = 'student:canonical:12345678Z' WHERE UUID_OPERATION = " . $db->quote($op));

        Assert::same('OUTBOX_QUEUED', $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test')['state']);
    }

    public function testOutboxCheckpointRefusesWrongRecipientHashOrPrematureDelivery(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR);
        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT', CLASSIFICATION = 'BILLABLE'");
        $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR);

        $queue = new NotificationOutboxRepository(new UuidGenerator());
        foreach ((new NovicePromotionSecretaryNotificationPlan())->build(
            $op, 10, 'VALIDATED', 'student@example.test', 'secretary@example.test'
        ) as $message) {
            $queue->enqueue($db, $message);
        }

        $db->exec("UPDATE notification_outbox SET RECIPIENT_HASH = REPEAT('0', 64) WHERE RECIPIENT_TYPE = 'ALUMNE'");
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'),
            409
        );
        Assert::same('SIF_PROJECTED', $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn());
        $db->exec("UPDATE notification_outbox SET RECIPIENT_HASH = " . $db->quote(hash('sha256', 'student@example.test')) . " WHERE RECIPIENT_TYPE = 'ALUMNE'");

        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'unconfigured@example.test'),
            409
        );
        $db->exec("UPDATE inscripcions SET CORREU = 'changed@example.test' WHERE ID = 10");
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'),
            409
        );
        $db->exec("UPDATE inscripcions SET CORREU = 'student@example.test' WHERE ID = 10");

        $db->exec("UPDATE notification_outbox SET STATUS = 'SENDING' WHERE RECIPIENT_TYPE = 'ALUMNE'");
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'),
            409
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());

        $db->exec("UPDATE notification_outbox SET STATUS = 'PENDING' WHERE RECIPIENT_TYPE = 'ALUMNE'");
        Assert::same(
            'OUTBOX_QUEUED',
            $repo->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test')['state']
        );
    }

    public function testExtraOrMaliciousOutboxPayloadCannotAdvanceJournal(): void
    {
        [$db, $op] = $this->stage();
        $repo = $this->repo();
        $repo->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        $repo->confirmLegacy($db, $db, self::REQUEST, self::ACTOR);
        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT', CLASSIFICATION = 'BILLABLE'");
        $repo->confirmProjection($db, $db, self::REQUEST, self::ACTOR);

        $queue = new NotificationOutboxRepository(new UuidGenerator());
        foreach ((new NovicePromotionSecretaryNotificationPlan())->build(
            $op, 10, 'VALIDATED', 'student@example.test', 'secretary@example.test'
        ) as $message) {
            $queue->enqueue($db, $message);
        }

        $db->exec(
            "UPDATE notification_outbox
             SET PAYLOAD_JSON = JSON_SET(PAYLOAD_JSON, '$.alternate_recipient', 'attacker@example.test')
             WHERE RECIPIENT_TYPE = 'ALUMNE'"
        );
        Assert::throws(
            SifException::class,
            fn () => $repo->confirmOutbox(
                $db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'
            ),
            409
        );
        Assert::same(
            'SIF_PROJECTED',
            $db->query('SELECT STATE FROM novice_secretary_decision_journal')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn()
        );

        $db->exec(
            "UPDATE notification_outbox
             SET PAYLOAD_JSON = JSON_REMOVE(PAYLOAD_JSON, '$.alternate_recipient')
             WHERE RECIPIENT_TYPE = 'ALUMNE'"
        );
        Assert::same(
            'OUTBOX_QUEUED',
            $repo->confirmOutbox(
                $db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test'
            )['state']
        );
    }

    private function repo(): NoviceSecretaryDecisionJournalRepository
    {
        return new NoviceSecretaryDecisionJournalRepository(
            new UuidGenerator(),
            new NoviceSecretaryDecisionJournalPolicy()
        );
    }

    private function stage(): array
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY, CURS VARCHAR(12) NOT NULL, DNI VARCHAR(20) NOT NULL, CORREU VARCHAR(254) NOT NULL
            )'
        );
        $db->exec(
            'CREATE TEMPORARY TABLE recent_titulat (
                ID INT PRIMARY KEY, ID_INSC INT NOT NULL, VALIDAT INT NOT NULL
            )'
        );
        $db->exec("INSERT INTO inscripcions VALUES (10, 'JASOM', '12345678Z', 'student@example.test')");
        $db->exec('INSERT INTO recent_titulat VALUES (1, 10, 0)');

        $op = (new UuidGenerator())->generate();
        $db->prepare(
            'INSERT INTO commercial_operation
             (UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
              SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, CLASSIFICATION,
              CLASSIFICATION_REASON, STATUS, CURRENCY, GROSS_AMOUNT, DISCOUNT_AMOUNT,
              NET_AMOUNT, PRICE_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $op, 'NOVICE|JOURNAL|' . $op, 'ENROLLMENT', 'WEB',
            'CURS', '10', 'CURS', 'JASOM', 'PENDING_VALIDATION',
            'NOVICE_REVIEW', 'PENDING_VALIDATION', 'EUR',
            '90.00', '0.00', '90.00', '{}', '{}',
        ]);

        $db->prepare(
            'INSERT INTO commercial_operation_party
             (UUID_OPERATION, PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO, SNAPSHOT_JSON)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$op, 'student:canonical:12345678Z', 'PARTICIPANT', '12345678Z', 'Test Person', '{}']);

        $db->prepare(
            'INSERT INTO discount_validation
             (UUID_VALIDATION, UUID_OPERATION, DISCOUNT_TYPE, SUBJECT_PARTY_KEY,
              STATUS, RULE_VERSION, RULE_SNAPSHOT_JSON, REQUESTED_AT, IDEMPOTENCY_KEY)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (new UuidGenerator())->generate(),
            $op, 'NOVICE_TEACHER', 'student:canonical:12345678Z',
            'PENDING', 'NOVICE_JASOM_V1', '{"source":"journal-test"}',
            '2026-10-09 08:00:00', 'NOVICE|JOURNAL|VALIDATION|' . $op,
        ]);
        return [$db, $op];
    }
}
