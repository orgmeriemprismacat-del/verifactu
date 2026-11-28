<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\GiftReservationNotificationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GiftReservationNotificationServiceTest
{
    public function testEnqueuesThreeIdempotentReservationNotificationsWithoutGiftCode(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        );

        $first = $service->enqueueBundle($db, $this->snapshot());
        $second = $service->enqueueBundle($db, $this->snapshot());

        Assert::same(77, $first['gift_id']);
        Assert::same(true, $first['webmaster_required']);
        Assert::same(3, count($first['notifications']));
        Assert::same(3, (int) $db->query(
            "SELECT COUNT(*) FROM notification_outbox
             WHERE TEMPLATE_CODE LIKE 'GIFT_RESERVATION_%'"
        )->fetchColumn());

        foreach ($second['notifications'] as $notification) {
            Assert::same(true, $notification['idempotency_reused']);
        }

        $rows = $db->query(
            "SELECT TEMPLATE_CODE, RECIPIENT_HASH, PAYLOAD_JSON
             FROM notification_outbox
             WHERE TEMPLATE_CODE LIKE 'GIFT_RESERVATION_%'
             ORDER BY TEMPLATE_CODE"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $expectedHashes = [
            'GIFT_RESERVATION_BUYER_CONFIRMATION' => hash('sha256', 'buyer@example.test'),
            'GIFT_RESERVATION_INTERNAL_CONFIRMATION' => hash('sha256', 'gestio@prisma.cat'),
            'GIFT_RESERVATION_WEBMASTER_CONFIRMATION' => hash('sha256', 'webmaster@formacio.prisma.cat'),
        ];
        foreach ($rows as $row) {
            Assert::same($expectedHashes[$row['TEMPLATE_CODE']], $row['RECIPIENT_HASH']);
            Assert::same(64, strlen((string) $row['RECIPIENT_HASH']));
            if (str_contains((string) $row['PAYLOAD_JSON'], 'SECRET-REGAL-77')) {
                Assert::fail('Reservation outbox must not persist redeemable gift code');
            }
        }
    }

    public function testExistingTwoMessageBundleDoesNotGainHistoricalWebmasterDelivery(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        $service->enqueueBundle($db, $this->snapshot());
        $db->exec("DELETE FROM notification_outbox WHERE TEMPLATE_CODE = 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION'");
        $replay = $service->enqueueBundle($db, $this->snapshot());
        Assert::same(false, $replay['webmaster_required']);
        Assert::same(2, count($replay['notifications']));
        foreach ($replay['notifications'] as $notification) {
            Assert::same(true, $notification['idempotency_reused']);
        }
    }

    private function snapshot(): array
    {
        return [
            'gift' => [
                'ID' => 77,
                'NOM_CURS' => 'Comunicacio assertiva',
                'CCURS' => 'COM',
                'MAILC' => 'buyer@example.test',
                'CODI' => 'SECRET-REGAL-77',
                'IMPORT' => '120.00',
            ],
        ];
    }
}
