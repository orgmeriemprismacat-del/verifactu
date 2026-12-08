<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\GiftReservationNotificationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GiftReservationNotificationServiceTest
{
    public function testEnqueuesFourIdempotentReservationNotificationsWithoutGiftCode(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        );

        $first = $service->enqueueBundle($db, $this->snapshot(), true, $this->hashes());
        $second = $service->enqueueBundle($db, $this->snapshot(), false, $this->hashes());

        Assert::same(77, $first['gift_id']);
        Assert::same(true, $first['webmaster_required']);
        Assert::same(true, $first['gestio_short_required']);
        Assert::same(4, count($first['notifications']));
        Assert::same(4, (int) $db->query(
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
            'GIFT_RESERVATION_INTERNAL_GESTIO_SHORT' => hash('sha256', 'gestio@prisma.cat'),
            'GIFT_RESERVATION_WEBMASTER_CONFIRMATION' => hash('sha256', 'webmaster@formacio.prisma.cat'),
        ];
        foreach ($rows as $row) {
            Assert::same($expectedHashes[$row['TEMPLATE_CODE']], $row['RECIPIENT_HASH']);
            Assert::same(64, strlen((string) $row['RECIPIENT_HASH']));
            $payload = json_decode((string) $row['PAYLOAD_JSON'], true);
            if ($row['TEMPLATE_CODE'] !== 'GIFT_RESERVATION_BUYER_CONFIRMATION') {
                Assert::same($this->hashes()[$row['TEMPLATE_CODE']], $payload['internal_content_sha256']);
            }
            if (str_contains((string) $row['PAYLOAD_JSON'], 'SECRET-REGAL-77')) {
                Assert::fail('Reservation outbox must not persist redeemable gift code');
            }
        }
    }

    public function testEmptyHistoricalReservationRequiresReconciliation(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, fn () => $service->enqueueBundle($db, $this->snapshot(), false, $this->hashes()));
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM notification_outbox")->fetchColumn());
    }

    public function testChangedInternalContentCannotReuseNotificationIdentity(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        $service->enqueueBundle($db, $this->snapshot(), true, $this->hashes());
        $changed = $this->hashes();
        $changed['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT'] = hash('sha256', 'changed');
        Assert::throws(SifException::class, fn () => $service->enqueueBundle($db, $this->snapshot(), false, $changed));
        Assert::same(4, (int) $db->query("SELECT COUNT(*) FROM notification_outbox")->fetchColumn());
    }

    public function testPreviousShortSubjectReplaysWithoutChangingPersistedMessage(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        $old = $this->hashes();
        $original = $service->enqueueBundle($db, $this->snapshot(), true, $old);
        $new = $old;
        $shortCodes = ['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT', 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION'];
        foreach ($shortCodes as $code) {
            $new[$code . '_PREVIOUS_SUBJECT'] = $old[$code];
            $new[$code] = hash('sha256', 'restored-subject-' . $code);
        }
        $before = $db->query('SELECT UUID_NOTIFICATION, PAYLOAD_JSON, STATUS FROM notification_outbox ORDER BY UUID_NOTIFICATION')->fetchAll(\PDO::FETCH_ASSOC);
        $replay = $service->enqueueBundle($db, $this->snapshot(), false, $new);
        foreach ($shortCodes as $code) {
            Assert::same(true, $replay['previous_short_subjects'][$code]);
        }
        foreach ($replay['notifications'] as $notification) {
            Assert::same(true, $notification['idempotency_reused']);
        }
        Assert::same($before, $db->query('SELECT UUID_NOTIFICATION, PAYLOAD_JSON, STATUS FROM notification_outbox ORDER BY UUID_NOTIFICATION')->fetchAll(\PDO::FETCH_ASSOC));
        $new[$shortCodes[0] . '_PREVIOUS_SUBJECT'] = hash('sha256', 'different-body');
        Assert::throws(SifException::class, fn () => $service->enqueueBundle($db, $this->snapshot(), false, $new));
        Assert::same($before, $db->query('SELECT UUID_NOTIFICATION, PAYLOAD_JSON, STATUS FROM notification_outbox ORDER BY UUID_NOTIFICATION')->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function testNewShortNoticesPreferRestoredSubjectEvenWithPreviousCandidate(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        $hashes = $this->hashes();
        foreach (['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT', 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION'] as $code) {
            $hashes[$code . '_PREVIOUS_SUBJECT'] = hash('sha256', 'old-' . $code);
        }
        $first = $service->enqueueBundle($db, $this->snapshot(), true, $hashes);
        $replay = $service->enqueueBundle($db, $this->snapshot(), false, $hashes);
        foreach (['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT', 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION'] as $code) {
            Assert::same(false, $first['previous_short_subjects'][$code]);
            Assert::same(false, $replay['previous_short_subjects'][$code]);
        }
    }

    public function testMissingFingerprintDoesNotCreatePartialBundle(): void
    {
        $db = TestDatabase::fresh();
        $service = new GiftReservationNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        Assert::throws(SifException::class, fn () => $service->enqueueBundle($db, $this->snapshot(), true));
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM notification_outbox")->fetchColumn());
    }

    public function testOriginalTwoMessageBundleDoesNotAcquireShortNotices(): void
    {
        $this->assertHistoricalBundle(false);
    }

    public function testExistingThreeMessageBundleKeepsMainWebmasterIdentityAndPayload(): void
    {
        $this->assertHistoricalBundle(true);
    }

    private function assertHistoricalBundle(bool $withWebmaster): void
    {
        $db = TestDatabase::fresh();
        $outbox = new NotificationOutboxRepository(new UuidGenerator());
        $original = [
            ['GIFT_RESERVATION_BUYER_CONFIRMATION', 'COMPRADOR', 'buyer@example.test', 'LEGACY_GIFT_BUYER_EMAIL_HASH'],
            ['GIFT_RESERVATION_INTERNAL_CONFIRMATION', 'GESTIO', 'gestio@prisma.cat', 'STATIC_GESTIO_EMAIL_HASH'],
        ];
        if ($withWebmaster) {
            $original[] = ['GIFT_RESERVATION_WEBMASTER_CONFIRMATION', 'WEBMASTER', 'webmaster@formacio.prisma.cat', 'STATIC_WEBMASTER_EMAIL_HASH'];
        }
        foreach ($original as [$code, $type, $recipient, $resolution]) {
            $outbox->enqueue($db, [
                'idempotency_key' => 'NOTIFY|' . $code . '|GIFT:77',
                'template_code' => $code,
                'template_version' => 'v1',
                'recipient_type' => $type,
                'recipient_hash' => hash('sha256', $recipient),
                'correlation_id' => 'GIFT_RESERVATION|77',
                'payload' => [
                    'source_type' => 'REGAL', 'gift_id' => 77, 'course_code' => 'COM',
                    'course_title' => 'Comunicacio assertiva', 'amount' => '120.00',
                    'currency' => 'EUR', 'gift_code_in_payload' => false,
                    'message_code' => $code, 'recipient_resolution' => $resolution,
                ],
            ]);
        }
        $service = new GiftReservationNotificationService($outbox);
        $bundle = $service->enqueueBundle($db, $this->snapshot(), false, $this->hashes());
        Assert::same($withWebmaster, $bundle['webmaster_required']);
        Assert::same(false, $bundle['gestio_short_required']);
        Assert::same($withWebmaster ? 3 : 2, count($bundle['notifications']));
        Assert::same($withWebmaster ? 3 : 2, (int) $db->query("SELECT COUNT(*) FROM notification_outbox")->fetchColumn());
        foreach ($bundle['notifications'] as $notification) {
            Assert::same(true, $notification['idempotency_reused']);
        }
    }

    private function hashes(): array
    {
        return [
            'GIFT_RESERVATION_INTERNAL_CONFIRMATION' => hash('sha256', 'confirmation'),
            'GIFT_RESERVATION_INTERNAL_GESTIO_SHORT' => hash('sha256', 'gestio'),
            'GIFT_RESERVATION_WEBMASTER_CONFIRMATION' => hash('sha256', 'webmaster'),
        ];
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
