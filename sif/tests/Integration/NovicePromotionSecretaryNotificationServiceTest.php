<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class NovicePromotionSecretaryNotificationServiceTest
{
    public function testCommittedApprovalEnqueuesTwoPrivateNotificationsAndReusesThem(): void
    {
        [$db, $uuid] = $this->stage('VALIDATED', 1);
        $service = $this->service();

        $first = $service->enqueueConfirmedDecision($db, $db, $uuid);
        $repeat = $service->enqueueConfirmedDecision($db, $db, $uuid);

        Assert::same('VALIDATED', $first['decision']);
        Assert::same(2, count($first['notifications']));
        Assert::same(false, $first['notifications'][0]['idempotency_reused']);
        Assert::same(false, $first['notifications'][1]['idempotency_reused']);
        Assert::same(true, $repeat['notifications'][0]['idempotency_reused']);
        Assert::same(true, $repeat['notifications'][1]['idempotency_reused']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());

        $rows = $db->query('SELECT TEMPLATE_CODE, RECIPIENT_HASH, PAYLOAD_JSON, STATUS FROM notification_outbox ORDER BY TEMPLATE_CODE')
            ->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            Assert::same('PENDING', $row['STATUS']);
            Assert::same(false, str_contains($row['PAYLOAD_JSON'], 'student@example.test'));
        }
        Assert::same(2, count($rows));
    }

    public function testCommittedRejectionEnqueuesWithoutGrantOrDelivery(): void
    {
        [$db, $uuid] = $this->stage('REJECTED', 2);
        $result = $this->service()->enqueueConfirmedDecision($db, $db, $uuid);

        Assert::same('REJECTED', $result['decision']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testPendingProjectionCannotEnqueueOrSend(): void
    {
        [$db, $uuid] = $this->stage('PENDING', 0, 'PENDING_VALIDATION');

        Assert::throws(SifException::class, fn () => $this->service()->enqueueConfirmedDecision($db, $db, $uuid), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
    }

    public function testDivergentLegacyDecisionOrIdentityCannotEnqueue(): void
    {
        [$db, $uuid] = $this->stage('VALIDATED', 2);

        Assert::throws(SifException::class, fn () => $this->service()->enqueueConfirmedDecision($db, $db, $uuid), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());

        $db->exec('UPDATE recent_titulat SET VALIDAT = 1');
        $db->exec("UPDATE inscripcions SET DNI = 'OTHER-STUDENT'");
        Assert::throws(SifException::class, fn () => $this->service()->enqueueConfirmedDecision($db, $db, $uuid), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
    }

    public function testRecipientDriftConflictsWithoutChangingCommittedOutbox(): void
    {
        [$db, $uuid] = $this->stage('VALIDATED', 1);
        $this->service()->enqueueConfirmedDecision($db, $db, $uuid);
        $db->exec("UPDATE inscripcions SET CORREU = 'other@example.test'");

        Assert::throws(SifException::class, fn () => $this->service()->enqueueConfirmedDecision($db, $db, $uuid), 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    private function service(): NovicePromotionSecretaryNotificationService
    {
        return new NovicePromotionSecretaryNotificationService(
            new NotificationOutboxRepository(new UuidGenerator()),
            new NovicePromotionSecretaryNotificationPlan(),
            'secretary@example.test'
        );
    }

    private function stage(string $decision, int $legacyStatus, string $status = 'READY_FOR_PAYMENT'): array
    {
        $db = TestDatabase::fresh();
        // TEMPORARY legacy fixtures, TEST database only; never deployed tables.
        $db->exec('CREATE TEMPORARY TABLE inscripcions (ID INT PRIMARY KEY, CURS VARCHAR(12), DNI VARCHAR(20), CORREU VARCHAR(254))');
        $db->exec('CREATE TEMPORARY TABLE recent_titulat (ID INT PRIMARY KEY, ID_INSC INT, VALIDAT INT)');
        $db->exec("INSERT INTO inscripcions VALUES (10, 'JASOM', '12345678Z', 'student@example.test')");
        $db->prepare('INSERT INTO recent_titulat VALUES (1, 10, ?)')->execute([$legacyStatus]);

        $uuid = (new UuidGenerator())->generate();
        $db->prepare(
            'INSERT INTO commercial_operation
             (UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
              SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, CLASSIFICATION,
              CLASSIFICATION_REASON, STATUS, CURRENCY, GROSS_AMOUNT, DISCOUNT_AMOUNT,
              NET_AMOUNT, PRICE_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid, 'NOVICE|NOTIFY|TEST|' . $uuid, 'ENROLLMENT', 'WEB',
            'CURS', '10', 'CURS', 'JASOM',
            $status === 'PENDING_VALIDATION' ? 'PENDING_VALIDATION' : 'BILLABLE',
            $status === 'PENDING_VALIDATION' ? 'NOVICE_REVIEW' : 'NOVICE_DECIDED',
            $status,
            'EUR', '90.00', '0.00', '90.00', '{}', '{}',
        ]);

        $db->prepare(
            'INSERT INTO commercial_operation_party
             (UUID_OPERATION, PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO, SNAPSHOT_JSON)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$uuid, 'test-student-12345678Z', 'PARTICIPANT', '12345678Z', 'Test Person', '{}']);

        $db->prepare(
            'INSERT INTO discount_validation
             (UUID_VALIDATION, UUID_OPERATION, DISCOUNT_TYPE, SUBJECT_PARTY_KEY,
              STATUS, RULE_VERSION, RULE_SNAPSHOT_JSON, REQUESTED_AT, IDEMPOTENCY_KEY,
              VALIDATED_AT, REJECTION_REASON)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (new UuidGenerator())->generate(), $uuid, 'NOVICE_TEACHER',
            'test-student-12345678Z', $decision, 'NOVICE_JASOM_V1',
            '{"test":true}', '2026-09-22 07:00:00', 'NOVICE|TEST|VALID|' . $uuid,
            $decision === 'VALIDATED' ? '2026-09-22 08:00:00' : null,
            $decision === 'REJECTED' ? 'SECRETARY_DENIED' : null,
        ]);

        return [$db, $uuid];
    }
}
