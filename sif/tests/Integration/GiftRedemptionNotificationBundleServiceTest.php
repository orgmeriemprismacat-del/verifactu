<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\GiftRedemptionNotificationBundleService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GiftRedemptionNotificationBundleServiceTest
{
    public function testSuccessfulRedemptionEnqueuesSixStableNotificationsWithoutRawEmail(): void
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY,
                CORREU VARCHAR(255) NOT NULL
            )'
        );
        $db->exec(
            "INSERT INTO inscripcions (ID, CORREU)
             VALUES (501, 'student@example.test')"
        );

        $service = new GiftRedemptionNotificationBundleService(
            new NotificationOutboxRepository(new UuidGenerator())
        );
        $execution = $this->execution();

        $first = $service->enqueue($db, $db, 501, $execution);
        $second = $service->enqueue($db, $db, 501, $execution);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(6, $first['count']);
        Assert::same(6, $second['count']);
        Assert::same(6, count($first['notifications']));
        Assert::same(6, count($second['notifications']));

        $firstByCode = [];
        foreach ($first['notifications'] as $item) {
            $firstByCode[(string) $item['message_code']] = (string) $item['uuid_notification'];
        }
        $secondByCode = [];
        foreach ($second['notifications'] as $item) {
            $secondByCode[(string) $item['message_code']] = (string) $item['uuid_notification'];
        }
        ksort($firstByCode);
        ksort($secondByCode);
        Assert::same($firstByCode, $secondByCode);

        Assert::same(
            6,
            (int) $db->query(
                "SELECT COUNT(*) FROM notification_outbox"
            )->fetchColumn()
        );

        $rows = $db->query(
            "SELECT TEMPLATE_CODE, STATUS, RECIPIENT_HASH, PAYLOAD_JSON
             FROM notification_outbox
             ORDER BY TEMPLATE_CODE"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $expectedCodes = [
            'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL',
            'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY',
            'GIFT_REDEEM_RESGUARD_PRIMARY',
            'GIFT_REDEEM_RESGUARD_SECONDARY',
            'GIFT_REDEEM_SECRETARY_CONFIRMATION',
            'GIFT_REDEEM_STUDENT_CONFIRMATION',
        ];
        $actualCodes = [];
        $recipients = [
            'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL' => 'inscripcions.prisma@gmail.com',
            'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY' => 'inscripcions@formacio.prisma.cat',
            'GIFT_REDEEM_RESGUARD_PRIMARY' => 'resguard.secretaria@formacio.prisma.cat',
            'GIFT_REDEEM_RESGUARD_SECONDARY' => 'resguard.secretaria@formacio.prisma.cat',
            'GIFT_REDEEM_SECRETARY_CONFIRMATION' => 'inscripcions@formacio.prisma.cat',
            'GIFT_REDEEM_STUDENT_CONFIRMATION' => 'student@example.test',
        ];

        foreach ($rows as $row) {
            $actualCodes[] = (string) $row['TEMPLATE_CODE'];
            Assert::same('PENDING', $row['STATUS']);
            Assert::same(hash('sha256', $recipients[$row['TEMPLATE_CODE']]), $row['RECIPIENT_HASH']);
            Assert::same(
                false,
                str_contains((string) $row['PAYLOAD_JSON'], 'student@example.test')
            );
            Assert::same(
                false,
                str_contains((string) $row['PAYLOAD_JSON'], 'GIFT-SECRET')
            );
        }

        sort($actualCodes);
        sort($expectedCodes);
        Assert::same($expectedCodes, $actualCodes);

        // Synthetic historical fixtures only. Production recipient hashes remain immutable.
        $historical = [
            'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY' => 'inscripcions@prisma.cat',
            'GIFT_REDEEM_SECRETARY_CONFIRMATION' => 'inscripcions@prisma.cat',
            'GIFT_REDEEM_RESGUARD_PRIMARY' => 'resguard.secretaria@prisma.cat',
            'GIFT_REDEEM_RESGUARD_SECONDARY' => 'resguard.secretaria@prisma.cat',
        ];
        $stmt = $db->prepare('UPDATE notification_outbox SET RECIPIENT_HASH = ? WHERE TEMPLATE_CODE = ?');
        foreach ($historical as $code => $oldAddress) {
            $stmt->execute([hash('sha256', $oldAddress), $code]);
        }

        $replay = $service->enqueue($db, $db, 501, $execution);
        Assert::same(true, $replay['idempotency_reused']);
        $replayedByCode = [];
        foreach ($replay['notifications'] as $item) {
            $replayedByCode[(string) $item['message_code']] = (string) $item['uuid_notification'];
        }
        ksort($replayedByCode);
        Assert::same($firstByCode, $replayedByCode);

        $delivery = new \Prisma\Sif\Service\NotificationOutboxDeliveryService(new UuidGenerator());
        foreach ($historical as $code => $oldAddress) {
            $claim = $delivery->claim(
                $db, $firstByCode[$code], 'SMTP',
                hash('sha256', $recipients[$code]), $code
            );
            Assert::same(false, $claim['should_send']);
            Assert::same('RECIPIENT_MISMATCH_REQUIRES_REVIEW', $claim['reason']);
            Assert::same('PENDING', $claim['status']);
            $read = $db->prepare('SELECT RECIPIENT_HASH FROM notification_outbox WHERE UUID_NOTIFICATION = ?');
            $read->execute([$firstByCode[$code]]);
            Assert::same(hash('sha256', $oldAddress), $read->fetchColumn());
        }
        Assert::same(false, $delivery->claim($db, $firstByCode['GIFT_REDEEM_RESGUARD_SECONDARY'])['should_send']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());

        // Simulate pre-cutover claims with the old hash, without any real SMTP.
        // An ambiguous claim and an acknowledged delivery must not be sent again.
        $sendingCode = 'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY';
        $sentCode = 'GIFT_REDEEM_RESGUARD_PRIMARY';
        foreach ([$sendingCode, $sentCode] as $code) {
            // Recreate pre-policy delivery history as a fixture. The current
            // claim must refuse the historical hash even if the caller agrees.
            $oldClaim = $delivery->claim(
                $db, $firstByCode[$code], 'SMTP',
                hash('sha256', $historical[$code]), $code
            );
            Assert::same(false, $oldClaim['should_send']);
            Assert::same('RECIPIENT_MISMATCH_REQUIRES_REVIEW', $oldClaim['reason']);
            $stmt->execute([hash('sha256', $recipients[$code]), $code]);
            $oldClaim = $delivery->claim(
                $db, $firstByCode[$code], 'SMTP',
                hash('sha256', $recipients[$code]), $code
            );
            Assert::same(true, $oldClaim['should_send']);
            $stmt->execute([hash('sha256', $historical[$code]), $code]);
            if ($code === $sentCode) {
                $delivery->complete(
                    $db, $firstByCode[$code], $oldClaim['uuid_delivery_attempt'], true
                );
            }
        }
        foreach ([$sendingCode => 'SENDING', $sentCode => 'SENT'] as $code => $status) {
            $claim = $delivery->claim(
                $db, $firstByCode[$code], 'SMTP',
                hash('sha256', $recipients[$code]), $code
            );
            Assert::same(false, $claim['should_send']);
            Assert::same($status, $claim['status']);
        }

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
    }

    public function testCannotEnqueueBeforeConsumedAndReconciledResult(): void
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY,
                CORREU VARCHAR(255) NOT NULL
            )'
        );
        $db->exec(
            "INSERT INTO inscripcions (ID, CORREU)
             VALUES (501, 'student@example.test')"
        );

        $execution = $this->execution();
        $execution['redemption']['status'] = 'RESERVED';

        Assert::throws(SifException::class, function () use ($db, $execution): void {
            (new GiftRedemptionNotificationBundleService(
                new NotificationOutboxRepository(new UuidGenerator())
            ))->enqueue($db, $db, 501, $execution);
        }, 409);

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM notification_outbox"
            )->fetchColumn()
        );
    }

    public function testAtomicBundleRollbackAndRecoveryOfExistingPartialBundle(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('CREATE TEMPORARY TABLE inscripcions (ID INT PRIMARY KEY, CORREU VARCHAR(255) NOT NULL)');
        $db->exec("INSERT INTO inscripcions VALUES (501, 'student@example.test')");
        $service = new GiftRedemptionNotificationBundleService(new NotificationOutboxRepository(new UuidGenerator()));
        $execution = $this->execution();
        $first = $service->enqueueAtomically($db, $db, 501, $execution);
        Assert::same(6, $first['count']);
        $ids = array_column($first['notifications'], 'uuid_notification', 'message_code');
        // Synthetic fixture of an older incomplete bundle. Leave the first
        // and last rows intact, then create a conflicting student fingerprint.
        $db->exec("DELETE FROM notification_outbox WHERE TEMPLATE_CODE NOT IN
            ('GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY', 'GIFT_REDEEM_STUDENT_CONFIRMATION')");
        $db->exec("UPDATE notification_outbox SET RECIPIENT_HASH = '" . hash('sha256', 'other@example.test') .
            "' WHERE TEMPLATE_CODE = 'GIFT_REDEEM_STUDENT_CONFIRMATION'");
        Assert::throws(SifException::class, fn () => $service->enqueueAtomically($db, $db, 501, $execution), 409);
        Assert::same(false, $db->inTransaction());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());

        // Restore only the synthetic recipient fixture, not production rows.
        $db->exec("UPDATE notification_outbox SET RECIPIENT_HASH = '" . hash('sha256', 'student@example.test') .
            "' WHERE TEMPLATE_CODE = 'GIFT_REDEEM_STUDENT_CONFIRMATION'");
        $delivery = new \Prisma\Sif\Service\NotificationOutboxDeliveryService(new UuidGenerator());
        $original = $ids['GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY'];
        $claim = $delivery->claim($db, $original, 'SMTP', hash('sha256', 'inscripcions@formacio.prisma.cat'),
            'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY');
        Assert::same(true, $claim['should_send']);
        $delivery->complete($db, $original, $claim['uuid_delivery_attempt'], true);
        $replay = $service->enqueueAtomically($db, $db, 501, $execution);
        $replayed = array_column($replay['notifications'], null, 'message_code');
        Assert::same($original, $replayed['GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY']['uuid_notification']);
        Assert::same('SENT', $replayed['GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY']['status']);
        Assert::same($ids['GIFT_REDEEM_STUDENT_CONFIRMATION'], $replayed['GIFT_REDEEM_STUDENT_CONFIRMATION']['uuid_notification']);
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(true, $service->enqueueAtomically($db, $db, 501, $execution)['idempotency_reused']);
        Assert::same(false, $delivery->claim($db, $original, 'SMTP',
            hash('sha256', 'inscripcions@formacio.prisma.cat'), 'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY')['should_send']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testBundlePreparationFailureRecordsOneJournaledIncident(): void
    {
        $db = TestDatabase::fresh();
        $execution = $this->execution();
        for ($i = 0; $i < 2; $i++) {
            GiftRedemptionNotificationBundleService::recordPreparationFailure(
                $db, 501, $execution['stage']['uuid_operation'], $execution['stage']['uuid_entitlement']
            );
        }
        Assert::same(false, $db->inTransaction());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu
            WHERE TIPUS_INCIDENCIA='UC018_GIFT_MAIL_BUNDLE_REVIEW' AND SOURCE_ID='501'")->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM sif_incident_action
            WHERE ACTION_TYPE='OPEN'")->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    private function execution(): array
    {
        return [
            'stage' => [
                'uuid_operation' => '11111111-1111-4111-8111-111111111111',
                'uuid_entitlement' => '22222222-2222-4222-8222-222222222222',
            ],
            'redemption' => [
                'status' => 'CONSUMED',
            ],
            'legacy_reconciliation' => [
                'status' => 'RECONCILED',
            ],
        ];
    }
}
