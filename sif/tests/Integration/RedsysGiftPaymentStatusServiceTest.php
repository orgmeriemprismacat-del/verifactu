<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysGiftPaymentStatusService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGiftPaymentStatusServiceTest
{
    public function testPendingBeforeServerCallback(): void
    {
        $db = TestDatabase::fresh();
        $this->createGiftIntent($db, '063000000602');

        $result = $this->service()->status($db, '063000000602');

        Assert::same('PENDING', $result['status']);
        Assert::same(77, $result['gift_id']);
        Assert::same(null, $result['queue_status']);
    }

    public function testExpiredUnnotifiedIntentRequiresReview(): void
    {
        $db = TestDatabase::fresh();
        $this->createGiftIntent($db, '063000000606');
        $db->exec(
            "UPDATE redsys_payment_intent
             SET EXPIRES_AT='2000-01-01 00:00:00'
             WHERE DS_ORDER='063000000606'"
        );

        $result = $this->service()->status($db, '063000000606');

        Assert::same('REVIEW', $result['status']);
        Assert::same('INTENT_EXPIRED', $result['queue_status']);
    }

    public function testRejectedNotificationIsAuthoritative(): void
    {
        $db = TestDatabase::fresh();
        $this->createGiftIntent($db, '063000000603');
        (new RedsysNotificationRepository())->recordReceived(
            $db,
            '063000000603',
            null,
            '50.00',
            '0190',
            true,
            $this->rawPayload('063000000603'),
            'ERROR'
        );

        $result = $this->service()->status($db, '063000000603');

        Assert::same('REJECTED', $result['status']);
    }

    public function testQueuedAndProcessedGiftStates(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createGiftIntent($db, '063000000604');
        $record = (new RedsysNotificationRepository())->recordReceived(
            $db,
            '063000000604',
            null,
            '50.00',
            '0000',
            true,
            $this->rawPayload('063000000604'),
            'VALIDATED'
        );

        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue($db, (int) $record['notification_id'], (string) $intent['UUID_INTENT']);

        $processing = $this->service()->status($db, '063000000604');
        Assert::same('PROCESSING', $processing['status']);
        Assert::same('QUEUED', $processing['queue_status']);

        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'PROCESSED', UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW()
             WHERE ID = ?"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            json_encode(['ok' => true, 'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'uuid_payment' => '22222222-2222-4222-8222-222222222222'], JSON_THROW_ON_ERROR),
            $job['ID'],
        ]);

        $confirmed = $this->service()->status($db, '063000000604');
        Assert::same('CONFIRMED', $confirmed['status']);
        Assert::same('PROCESSED', $confirmed['queue_status']);
        Assert::same('11111111-1111-4111-8111-111111111111', $confirmed['uuid_factura']);
        Assert::same('22222222-2222-4222-8222-222222222222', $confirmed['uuid_payment']);
        $db->exec("UPDATE redsys_callback_queue SET RESULT_JSON = NULL WHERE ID = " . (int) $job['ID']);
        Assert::same('REVIEW', $this->service()->status($db, '063000000604')['status']);
    }

    public function testProcessedWithoutFiscalIdentifiersRequiresReview(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createGiftIntent($db, '063000000605');
        $record = (new RedsysNotificationRepository())->recordReceived(
            $db,
            '063000000605',
            null,
            '50.00',
            '0000',
            true,
            $this->rawPayload('063000000605'),
            'VALIDATED'
        );

        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue($db, (int) $record['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare(
            "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED', PROCESSED_AT = NOW() WHERE ID = ?"
        )->execute([$job['ID']]);

        $result = $this->service()->status($db, '063000000605');

        Assert::same('REVIEW', $result['status']);
        Assert::same('PROCESSED', $result['queue_status']);
    }

    public function testNonGiftIntentIsNotDisclosedAsGiftStatus(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->status($db, 'DOESNOTEXIST');
        }, 404);
    }

    public function testWrongGiftIdentityAndSignedAmountMismatch(): void
    {
        $db = TestDatabase::fresh();
        $this->createGiftIntent($db, '063000000607');
        Assert::throws(SifException::class, fn () => $this->service()->status($db, '063000000607', 78), 404);
        (new RedsysNotificationRepository())->recordReceived($db, '063000000607', null, '49.00', '0000', true,
            $this->rawPayload('063000000607'), 'VALIDATED');
        Assert::same('REVIEW', $this->service()->status($db, '063000000607', 77)['status']);
    }

    private function service(): RedsysGiftPaymentStatusService
    {
        return new RedsysGiftPaymentStatusService(
            new RedsysPaymentIntentRepository(),
            new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator())
        );
    }

    private function createGiftIntent(\PDO $db, string $dsOrder): array
    {
        (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => null,
            'source_type' => 'REGAL',
            'source_id' => '77',
            'expected_amount' => '50.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'gift' => [
                    'ID' => 77,
                    'CODI' => 'REGAL-77',
                    'IMPORT' => '50.00',
                    'FACT_REL' => 0,
                ],
            ],
            'created_by' => 'test',
        ]);

        return (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder)
            ?? throw new \RuntimeException('Gift intent was not created');
    }

    private function rawPayload(string $dsOrder): array
    {
        return [
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA512_V2',
            'payload_hash' => hash('sha256', $dsOrder),
        ];
    }
}
