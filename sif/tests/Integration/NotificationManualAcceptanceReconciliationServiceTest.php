<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationManualAcceptanceReconciliationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class NotificationManualAcceptanceReconciliationServiceTest
{
    public function testConfirmedProviderEvidenceClosesAmbiguousHandoffWithoutResend(): void
    {
        $db = TestDatabase::fresh();
        $uuid = $this->enqueue($db);
        $claim = (new NotificationOutboxDeliveryService(new UuidGenerator()))
            ->claim($db, $uuid);
        $attempt = (string) $claim['uuid_delivery_attempt'];
        $db->prepare(
            "UPDATE notification_delivery_attempt
             SET STARTED_AT = DATE_SUB(CURRENT_TIMESTAMP(6), INTERVAL 5 MINUTE)
             WHERE UUID_DELIVERY_ATTEMPT = ?"
        )->execute([$attempt]);
        $result = (new NotificationManualAcceptanceReconciliationService())
            ->markAccepted($db, $uuid, $attempt, 'admin.audit', 'smtp-250-reference', 'LOG:ABC123');
        Assert::same('SENT', $result['status']);
        Assert::same(false, $result['sent_another_email']);
        $row = $db->query("SELECT STATUS FROM notification_outbox")->fetchColumn();
        Assert::same('SENT', $row);
        $history = $db->query(
            "SELECT STATUS, ERROR_DETAIL, PROVIDER_REF FROM notification_delivery_attempt"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('SENT', $history['STATUS']);
        Assert::same(true, str_contains((string) $history['ERROR_DETAIL'], 'admin.audit'));
        Assert::same('smtp-250-reference', $history['PROVIDER_REF']);
        $post = (new NotificationOutboxDeliveryService(new UuidGenerator()))
            ->claim($db, $uuid);
        Assert::same('ALREADY_SENT', $post['reason']);
    }

    public function testRecentSendingNoticeCannotBeManuallyClosed(): void
    {
        $db = TestDatabase::fresh();
        $uuid = $this->enqueue($db);
        $claim = (new NotificationOutboxDeliveryService(new UuidGenerator()))
            ->claim($db, $uuid);
        $blocked = false;
        try {
            (new NotificationManualAcceptanceReconciliationService())->markAccepted(
                $db, $uuid, (string) $claim['uuid_delivery_attempt'],
                'admin.audit', 'smtp-250-reference', 'LOG:ABC123'
            );
        } catch (\RuntimeException $error) {
            $blocked = true;
        }
        Assert::same(true, $blocked);
        Assert::same('SENDING', (string) $db->query(
            'SELECT STATUS FROM notification_outbox'
        )->fetchColumn());
    }

    private function enqueue(\PDO $db): string
    {
        $r = (new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db, [
            'idempotency_key' => 'TEST:manual-acceptance',
            'template_code' => 'GIFT_PAYMENT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'COMPRADOR',
            'recipient_hash' => hash('sha256', 'test@example.test'),
            'payload' => ['gift_id' => 1],
            'correlation_id' => 'TEST:manual-acceptance',
        ]);
        return (string) $r['uuid_notification'];
    }
}
