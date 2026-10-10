<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\NoviceSecretaryDecisionJournalRepository;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NoviceSecretarySmtpRecipientGuard;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Must run only on isolated SIF_ENV=test MySQL 8 with DRAFT journal migration.
 * No network transport, production credentials or SMTP is used.
 */
final class NovicePromotionSecretaryOutboxDeliveryGateTest
{
    private const REQUEST = 'uc111-delivery-gate-request';
    private const ACTOR = 'secretaria:test';

    public function testNoJournalPreventsClaimAndLeavesOutboxPending(): void
    {
        [$db, $op] = $this->stage();
        $this->queue($db, $op);
        $notification = $this->student($db);
        Assert::throws(SifException::class, fn () => $this->delivery()->claim($db, $notification), 409);
        $this->assertNoClaim($db);
    }

    public function testRequestedJournalPreventsClaimAndLeavesOutboxPending(): void
    {
        [$db, $op] = $this->stage();
        $journal = $this->journal();
        $journal->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $this->queue($db, $op);
        Assert::throws(SifException::class, fn () => $this->delivery()->claim($db, $this->student($db)), 409);
        $this->assertNoClaim($db);
    }

    public function testOnlyFullyAcknowledgedJournalAllowsOneClaim(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $notification = $this->student($db);

        $first = $this->delivery()->claim($db, $notification);
        Assert::same(true, $first['should_send']);
        Assert::same('SENDING', $first['status']);
        $repeat = $this->delivery()->claim($db, $notification);
        Assert::same(false, $repeat['should_send']);
        Assert::same('AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW', $repeat['reason']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testRecipientHashOrPayloadTamperingAfterCheckpointBlocksClaim(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $notification = $this->student($db);

        $db->exec("UPDATE notification_outbox SET RECIPIENT_HASH = REPEAT('0', 64) WHERE RECIPIENT_TYPE = 'ALUMNE'");
        Assert::throws(SifException::class, fn () => $this->delivery()->claim($db, $notification), 409);
        $this->assertNoClaim($db);

        $db->prepare(
            'UPDATE notification_outbox SET RECIPIENT_HASH = ? WHERE RECIPIENT_TYPE = ?'
        )->execute([hash('sha256', 'student@example.test'), 'ALUMNE']);

        $db->exec(
            "UPDATE notification_outbox SET PAYLOAD_JSON = JSON_SET(PAYLOAD_JSON, '$.inscription_id', 99)
             WHERE RECIPIENT_TYPE = 'ALUMNE'"
        );
        Assert::throws(SifException::class, fn () => $this->delivery()->claim($db, $notification), 409);
        $this->assertNoClaim($db);
    }

    public function testManualReviewRevokesFutureClaim(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $journal = $this->journal();
        $journal->requireManualReview($db, self::REQUEST, self::ACTOR, 'CONFLICT_REQUIRES_REVIEW');
        Assert::throws(SifException::class, fn () => $this->delivery()->claim($db, $this->student($db)), 409);
        $this->assertNoClaim($db);
    }

    public function testOrdinaryNotificationsKeepGenericClaimBehavior(): void
    {
        [$db] = $this->stage();
        $notice = (new NotificationOutboxRepository(new UuidGenerator()))->enqueue(
            $db,
            [
                'idempotency_key' => 'OTHER|TEST|DELIVERY',
                'template_code' => 'GENERIC_TEST',
                'template_version' => '1',
                'recipient_type' => 'TEST',
                'recipient_hash' => hash('sha256', 'other@example.test'),
                'correlation_id' => 'GENERIC|TEST',
                'payload' => ['test' => true],
            ]
        );
        $claim = $this->delivery()->claim($db, $notice['uuid_notification']);
        Assert::same(true, $claim['should_send']);
    }

    public function testDisguisedSecretaryNoticeCannotBypassJournalGate(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);

        // Simulate a malformed producer mutating both the key and template.
        // Correlation still identifies this as a secretary decision.
        $stmt = $db->prepare(
            'UPDATE notification_outbox
             SET IDEMPOTENCY_KEY = ?, TEMPLATE_CODE = ?
             WHERE UUID_NOTIFICATION = ?'
        );
        $stmt->execute(['NOTIFY|OTHER|DISGUISED', 'GENERIC_TEST', $uuid]);

        Assert::throws(
            SifException::class,
            fn () => $this->delivery()->claim($db, $uuid),
            409
        );
        $this->assertNoClaim($db);
    }

    public function testSifDecisionOrCanonicalHolderDriftAfterCheckpointBlocksClaim(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $notification = $this->student($db);

        $db->exec("UPDATE discount_validation SET STATUS = 'REJECTED', VALIDATED_AT = NULL");
        Assert::throws(
            SifException::class,
            fn () => $this->delivery()->claim($db, $notification),
            409
        );
        $this->assertNoClaim($db);

        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation_party SET PARTY_KEY = 'another-person' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::throws(
            SifException::class,
            fn () => $this->delivery()->claim($db, $notification),
            409
        );
        $this->assertNoClaim($db);

        $db->exec("UPDATE commercial_operation_party SET PARTY_KEY = 'student:canonical:12345678Z' WHERE UUID_OPERATION = " . $db->quote($op));
        $db->exec("UPDATE commercial_operation SET STATUS = 'CANCELLED' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::throws(
            SifException::class,
            fn () => $this->delivery()->claim($db, $notification),
            409
        );
        $this->assertNoClaim($db);

        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::same(true, $this->delivery()->claim($db, $notification)['should_send']);
    }

    public function testAConcurrentJournalLockPreventsClaimUntilReleased(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);

        $worker = TestDatabase::connect();
        $worker->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $db->beginTransaction();
        try {
            $lock = $db->prepare(
                'SELECT UUID_JOURNAL FROM novice_secretary_decision_journal
                 WHERE UUID_OPERATION = ? FOR UPDATE'
            );
            $lock->execute([$op]);
            Assert::same(true, is_string($lock->fetchColumn()));

            // The worker must not bypass the journal by locking only outbox.
            // A real second MySQL session should time out without claiming.
            Assert::throws(
                SifException::class,
                fn () => $this->delivery()->claim($worker, $uuid),
                503
            );

            Assert::same(0, (int) $db->query(
                'SELECT COUNT(*) FROM notification_delivery_attempt'
            )->fetchColumn());
            Assert::same('PENDING', (string) $db->query(
                "SELECT STATUS FROM notification_outbox WHERE RECIPIENT_TYPE = 'ALUMNE'"
            )->fetchColumn());
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }

        // Once the journal lock is released, this same authorized message
        // can be claimed exactly once by the second worker connection.
        $result = $this->delivery()->claim($worker, $uuid);
        Assert::same(true, $result['should_send']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM notification_delivery_attempt'
        )->fetchColumn());
    }

    public function testSmtpTransportRecipientMatchesFrozenJournalDigest(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);
        $claim = $this->delivery()->claim($db, $uuid);
        Assert::same(true, $claim['should_send']);

        $guard = new NoviceSecretarySmtpRecipientGuard();
        Assert::same(
            'student@example.test',
            $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], ' Student@Example.Test '
            )
        );
        Assert::throws(
            SifException::class,
            fn () => $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'changed@example.test'
            ),
            409
        );
        Assert::same('SENDING', (string) $db->query(
            "SELECT STATUS FROM notification_outbox WHERE RECIPIENT_TYPE = 'ALUMNE'"
        )->fetchColumn());
    }

    public function testSmtpRecipientGuardRejectsMissingAttemptAndJournalReview(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);
        $guard = new NoviceSecretarySmtpRecipientGuard();

        Assert::throws(
            SifException::class,
            fn () => $guard->authorize(
                $db, $uuid, (new UuidGenerator())->generate(), 'student@example.test'
            ),
            409
        );

        $claim = $this->delivery()->claim($db, $uuid);
        $this->journal()->requireManualReview(
            $db, self::REQUEST, self::ACTOR, 'SMTP_RECIPIENT_REVIEW'
        );
        Assert::throws(
            SifException::class,
            fn () => $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            ),
            409
        );
    }

    public function testSmtpRecipientGuardRejectsCompletedFailedAttempt(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);
        $claim = $this->delivery()->claim($db, $uuid);

        $this->delivery()->complete(
            $db, $uuid, $claim['uuid_delivery_attempt'], false, null, 'SMTP_TEST_FAILED'
        );
        Assert::throws(
            SifException::class,
            fn () => (new NoviceSecretarySmtpRecipientGuard())->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            ),
            409
        );
    }

    public function testSmtpRecipientGuardRejectsSifDriftAfterClaimBeforeSend(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);
        $claim = $this->delivery()->claim($db, $uuid);
        $guard = new NoviceSecretarySmtpRecipientGuard();

        $db->exec("UPDATE discount_validation SET STATUS = 'REJECTED', VALIDATED_AT = NULL");
        Assert::throws(
            SifException::class,
            fn () => $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            ),
            409
        );

        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation_party SET PARTY_KEY = 'other-student' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::throws(
            SifException::class,
            fn () => $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            ),
            409
        );

        $db->exec("UPDATE commercial_operation_party SET PARTY_KEY = 'student:canonical:12345678Z' WHERE UUID_OPERATION = " . $db->quote($op));
        Assert::same(
            'student@example.test',
            $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            )
        );
    }

    public function testSmtpRecipientGuardDetectsPostClaimDecisionPayloadDrift(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);
        $claim = $this->delivery()->claim($db, $uuid);
        $guard = new NoviceSecretarySmtpRecipientGuard();

        $db->prepare(
            "UPDATE notification_outbox
             SET PAYLOAD_JSON = JSON_SET(PAYLOAD_JSON, '$.decision', 'REJECTED')
             WHERE UUID_NOTIFICATION = ?"
        )->execute([$uuid]);
        Assert::throws(
            SifException::class,
            fn () => $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            ),
            409
        );
        Assert::same('SENDING', (string) $db->query(
            "SELECT STATUS FROM notification_outbox WHERE RECIPIENT_TYPE = 'ALUMNE'"
        )->fetchColumn());

        $db->prepare(
            "UPDATE notification_outbox
             SET PAYLOAD_JSON = JSON_SET(PAYLOAD_JSON, '$.decision', 'VALIDATED')
             WHERE UUID_NOTIFICATION = ?"
        )->execute([$uuid]);
        Assert::same(
            'student@example.test',
            $guard->authorize(
                $db, $uuid, $claim['uuid_delivery_attempt'], 'student@example.test'
            )
        );
    }

    public function testKnownJournalNoticeCannotBecomeGenericWhenAllThreeMarkersDisappear(): void
    {
        [$db, $op] = $this->stage();
        $this->completeJournal($db, $op);
        $uuid = $this->student($db);

        $stmt = $db->prepare(
            'UPDATE notification_outbox
             SET IDEMPOTENCY_KEY = ?, TEMPLATE_CODE = ?, CORRELATION_ID = ?
             WHERE UUID_NOTIFICATION = ?'
        );
        $stmt->execute([
            'OTHER|GENERIC|CORRUPTED',
            'GENERIC_NOTIFICATION',
            'OTHER|CORRELATION',
            $uuid,
        ]);

        // None of the visible markers signals UC-111 anymore, but journal
        // membership must still prevent a claim and leave PENDING unchanged.
        Assert::throws(
            SifException::class,
            fn () => $this->delivery()->claim($db, $uuid),
            409
        );
        $this->assertNoClaim($db);
    }

    private function assertNoClaim(\PDO $db): void
    {
        Assert::same('PENDING', (string) $db->query(
            "SELECT STATUS FROM notification_outbox WHERE RECIPIENT_TYPE = 'ALUMNE'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    private function delivery(): NotificationOutboxDeliveryService
    {
        return new NotificationOutboxDeliveryService(new UuidGenerator());
    }

    private function journal(): NoviceSecretaryDecisionJournalRepository
    {
        return new NoviceSecretaryDecisionJournalRepository(
            new UuidGenerator(),
            new NoviceSecretaryDecisionJournalPolicy()
        );
    }

    private function student(\PDO $db): string
    {
        return (string) $db->query(
            "SELECT UUID_NOTIFICATION FROM notification_outbox WHERE RECIPIENT_TYPE = 'ALUMNE'"
        )->fetchColumn();
    }

    private function queue(\PDO $db, string $op): void
    {
        $outbox = new NotificationOutboxRepository(new UuidGenerator());
        $plan = new NovicePromotionSecretaryNotificationPlan();
        foreach ($plan->build($op, 10, 'VALIDATED', 'student@example.test', 'secretary@example.test') as $msg) {
            $outbox->enqueue($db, $msg);
        }
    }

    private function completeJournal(\PDO $db, string $op): void
    {
        $journal = $this->journal();
        $journal->begin($db, self::REQUEST, $op, 10, 1, self::ACTOR);
        $db->exec('UPDATE recent_titulat SET VALIDAT = 1 WHERE ID_INSC = 10');
        $journal->confirmLegacy($db, $db, self::REQUEST, self::ACTOR);
        $db->exec("UPDATE discount_validation SET STATUS = 'VALIDATED', VALIDATED_AT = '2026-10-09 10:00:00'");
        $db->exec("UPDATE commercial_operation SET STATUS = 'READY_FOR_PAYMENT', CLASSIFICATION = 'BILLABLE'");
        $journal->confirmProjection($db, $db, self::REQUEST, self::ACTOR);
        $this->queue($db, $op);
        $journal->confirmOutbox($db, $db, self::REQUEST, self::ACTOR, 'secretary@example.test');
    }

    private function stage(): array
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY, CURS VARCHAR(12) NOT NULL,
                DNI VARCHAR(20) NOT NULL, CORREU VARCHAR(254) NOT NULL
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
            $op, 'NOVICE|CLAIM|TEST|' . $op, 'ENROLLMENT', 'WEB',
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
            (new UuidGenerator())->generate(), $op, 'NOVICE_TEACHER',
            'student:canonical:12345678Z', 'PENDING',
            'NOVICE_JASOM_V1', '{"test":true}',
            '2026-10-09 08:00:00', 'NOVICE|CLAIM|VALIDATION|' . $op,
        ]);

        return [$db, $op];
    }
}
