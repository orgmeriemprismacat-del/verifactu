<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyGiftInvoicePayloadBuilder;
use Prisma\Sif\Service\GiftPaymentNotificationService;
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysGiftInvoiceService;
use Prisma\Sif\Service\RedsysGiftPaymentIntentService;
use Prisma\Sif\Service\RedsysGiftPaymentStatusService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGiftWorkerEndToEndTest
{
    public function testGiftCallbackWorkerAndReplayKeepInvoicePaymentAndEntitlementIdempotent(): void
    {
        $this->exerciseCallbackAndReplay(false);
    }

    public function testGiftCallbackRetriesAfterOutboxInsertFailsPostCommit(): void
    {
        $this->exerciseCallbackAndReplay(true);
    }

    private function exerciseCallbackAndReplay(bool $failFirstEnqueue): void
    {
        $db = TestDatabase::fresh();
        $dsOrder = '770000000101';

        $intent = (new RedsysGiftPaymentIntentService(
            new LegacyGiftSnapshotRepository(),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator()
        ))->create(
            $db,
            new RedsysGiftWorkerLegacyPdo($this->snapshot()['gift']),
            [
                'gift_id' => 77,
                'terminal' => '1',
                'ds_order' => $dsOrder,
                'created_by' => 'pay-prisma-cat',
            ]
        );

        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_operation WHERE OPERATION_TYPE='GIFT_PURCHASE'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM commercial_operation_line'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM commercial_operation_party'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM operation_line_invoice_link'
        )->fetchColumn());

        $notifications = new RedsysNotificationRepository();
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $callback = new RedsysCallbackService(
            new RedsysPaymentIntentRepository(),
            $notifications,
            $queue,
            new IncidentRepository()
        );

        $firstCallback = $callback->receiveCallback(
            $db,
            $this->callbackPayload($dsOrder),
            true
        );
        $duplicateCallback = $callback->receiveCallback(
            $db,
            $this->callbackPayload($dsOrder),
            true
        );

        Assert::same('QUEUED', $firstCallback['queue_status']);
        Assert::same(true, $duplicateCallback['duplicate']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

        $handler = new RedsysGiftInvoiceService(
            $notifications,
            new LegacyGiftSnapshotRepository(),
            new LegacyGiftInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            null,
            new GiftPaymentNotificationService(new NotificationOutboxRepository(new UuidGenerator()))
        );
        // Same amount is not proof of ownership of the bank receipt.
        $storedIntent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder);
        $frozen = json_decode((string) $storedIntent['SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $foreign = $frozen;
        $foreign['gift']['ID'] = 78;
        Assert::throws(SifException::class, static function () use ($handler, $db, $dsOrder, $foreign): void {
            $handler->issueFromIntentSnapshot($db, $dsOrder, $foreign);
        }, 409);

        $changed = $frozen;
        $changed['gift']['CODI'] = 'OTHER-GIFT-CODE';
        Assert::throws(SifException::class, static function () use ($handler, $db, $dsOrder, $changed): void {
            $handler->issueFromIntentSnapshot($db, $dsOrder, $changed);
        }, 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());

        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM notification_outbox WHERE TEMPLATE_CODE='GIFT_PAYMENT_CONFIRMED'")->fetchColumn());

        $worker = new RedsysCallbackWorker(
            $queue,
            new RedsysCallbackDispatcher([$handler]),
            new IncidentRepository(),
            5
        );

        $firstAt = new \DateTimeImmutable('2030-10-04 10:00:00');
        $committedBeforeRetry = null;
        if ($failFirstEnqueue) {
            // TestDatabase::fresh() enforces localhost + sif_test* + SIF_ENV=test.
            // Inject a real SQL failure only on this connection and gift template.
            // No production schema or application code is changed.
            $db->exec("CREATE TRIGGER test_uc017_gift_outbox_failure BEFORE INSERT ON notification_outbox
                FOR EACH ROW BEGIN
                    IF NEW.TEMPLATE_CODE = 'GIFT_PAYMENT_CONFIRMED' AND @uc017_fail_gift_outbox = 1 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic gift outbox failure';
                    END IF;
                END");
            try {
                $db->exec('SET @uc017_fail_gift_outbox = 1');
                $failed = $worker->runOne($db, 'gift-worker-failed-enqueue', $firstAt);
                Assert::same(false, $failed['ok']);
                Assert::same('RETRY', $failed['status']);
                Assert::same('RETRY', (string) $db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM redsys_callback_queue')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM notification_outbox WHERE TEMPLATE_CODE='GIFT_PAYMENT_CONFIRMED'")->fetchColumn());
                $committedBeforeRetry = [
                    'invoice' => (string) $db->query('SELECT UUID_FACTURA FROM factura')->fetchColumn(),
                    'payment' => (string) $db->query('SELECT UUID_PAYMENT FROM payment_transaction')->fetchColumn(),
                    'entitlement' => (string) $db->query('SELECT UUID_ENTITLEMENT FROM commercial_entitlement')->fetchColumn(),
                ];
            } finally {
                $db->exec('SET @uc017_fail_gift_outbox = NULL');
                $db->exec('DROP TRIGGER test_uc017_gift_outbox_failure');
            }
            // The first technical retry is due after one minute. Let the real
            // queue claim it, rather than editing the failed job's state.
            $firstAt = $firstAt->modify('+1 minute');
        }
        $first = $worker->runOne($db, 'gift-worker-a', $firstAt);

        Assert::same(true, $first['ok']);
        Assert::same($failFirstEnqueue, $first['idempotency_reused']);
        Assert::same($failFirstEnqueue, $first['gift_entitlement']['idempotency_reused']);
        if ($committedBeforeRetry !== null) {
            Assert::same($committedBeforeRetry['invoice'], $first['uuid_factura']);
            Assert::same($committedBeforeRetry['payment'], $first['uuid_payment']);
            Assert::same($committedBeforeRetry['entitlement'], $first['gift_entitlement']['uuid_entitlement']);
        }
        Assert::same('UNCLAIMED', $first['gift_entitlement']['holder_state']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_operation WHERE OPERATION_TYPE='GIFT_PURCHASE'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_entitlement WHERE ENTITLEMENT_TYPE='GIFT'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_entitlement_event WHERE ACTION='ISSUE'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM operation_line_invoice_link'
        )->fetchColumn());

        $operation = $db->query(
            "SELECT UUID_OPERATION, UUID_INTENT, UUID_FACTURA, UUID_PAYMENT, STATUS
             FROM commercial_operation
             WHERE OPERATION_TYPE='GIFT_PURCHASE'"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same($intent['uuid_operation'], $operation['UUID_OPERATION']);
        Assert::same($intent['uuid_intent'], $operation['UUID_INTENT']);
        Assert::same($first['uuid_factura'], $operation['UUID_FACTURA']);
        Assert::same($first['uuid_payment'], $operation['UUID_PAYMENT']);
        Assert::same('PAID', $operation['STATUS']);
        Assert::same(
            $operation['UUID_OPERATION'],
            (string) $db->query(
                "SELECT ORIGIN_UUID_OPERATION
                 FROM commercial_entitlement
                 WHERE ENTITLEMENT_TYPE='GIFT'"
            )->fetchColumn()
        );

        $notice = $this->assertGiftNotice($db, $dsOrder, $first);
        Assert::same(false, $first['notification_outbox']['idempotency_reused']);
        Assert::same($notice['UUID_NOTIFICATION'], $first['notification_outbox']['uuid_notification']);

        $status = (new RedsysGiftPaymentStatusService(
            new RedsysPaymentIntentRepository(),
            $notifications,
            $queue
        ))->status($db, $dsOrder);

        Assert::same('CONFIRMED', $status['status']);
        Assert::same($first['uuid_factura'], $status['uuid_factura']);
        Assert::same($first['uuid_payment'], $status['uuid_payment']);

        $job = $db->query('SELECT ID, UUID_FACTURA, UUID_PAYMENT FROM redsys_callback_queue')
            ->fetch(\PDO::FETCH_ASSOC);
        $replayAt = $firstAt->modify('+1 minute');
        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS='RETRY', AVAILABLE_AT=?, PROCESSED_AT=NULL,
                 LOCKED_AT=NULL, LOCKED_BY=NULL
             WHERE ID=?"
        )->execute([$replayAt->format('Y-m-d H:i:s'), (int) $job['ID']]);

        $second = $worker->runOne(
            $db,
            'gift-worker-b',
            $replayAt
        );

        Assert::same(true, $second['ok']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(true, $second['gift_entitlement']['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(
            $first['gift_entitlement']['uuid_entitlement'],
            $second['gift_entitlement']['uuid_entitlement']
        );

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_operation WHERE OPERATION_TYPE='GIFT_PURCHASE'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_entitlement WHERE ENTITLEMENT_TYPE='GIFT'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM commercial_entitlement_event WHERE ACTION='ISSUE'"
        )->fetchColumn());

        $replayedNotice = $this->assertGiftNotice($db, $dsOrder, $second);
        Assert::same($notice['UUID_NOTIFICATION'], $replayedNotice['UUID_NOTIFICATION']);
        Assert::same($notice['PAYLOAD_JSON'], $replayedNotice['PAYLOAD_JSON']);
        Assert::same(true, $second['notification_outbox']['idempotency_reused']);

        $after = $db->query(
            'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT FROM redsys_callback_queue'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $after['STATUS']);
        Assert::same($failFirstEnqueue ? 3 : 2, (int) $after['ATTEMPTS']);
        Assert::same($job['UUID_FACTURA'], $after['UUID_FACTURA']);
        Assert::same($job['UUID_PAYMENT'], $after['UUID_PAYMENT']);

        Assert::same((string) $intent['uuid_intent'], (string) (
            $db->query('SELECT UUID_INTENT FROM redsys_payment_intent')->fetchColumn()
        ));
    }

    /** The notification is part of the confirmed purchase replay, never a second purchase. */
    private function assertGiftNotice(\PDO $db, string $dsOrder, array $result): array
    {
        $stmt = $db->prepare("SELECT * FROM notification_outbox WHERE TEMPLATE_CODE='GIFT_PAYMENT_CONFIRMED'");
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(1, count($rows));
        $notice = $rows[0];
        Assert::same('NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:' . $dsOrder, $notice['IDEMPOTENCY_KEY']);
        Assert::same('COMPRADOR', $notice['RECIPIENT_TYPE']);
        Assert::same(hash('sha256', 'compradora@example.test'), $notice['RECIPIENT_HASH']);
        Assert::same($result['uuid_factura'], $notice['UUID_FACTURA']);
        Assert::same($result['uuid_payment'], $notice['UUID_PAYMENT']);
        Assert::same('PENDING', $notice['STATUS']);
        $payload = json_decode($notice['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
        Assert::same('REGAL', $payload['source_type']);
        Assert::same(77, $payload['gift_id']);
        Assert::same($dsOrder, $payload['ds_order']);
        Assert::same($result['gift_entitlement']['uuid_entitlement'], $payload['uuid_entitlement']);
        Assert::same(false, $payload['gift_code_in_payload']);
        Assert::same(false, str_contains($notice['PAYLOAD_JSON'], 'REGAL-77'));
        Assert::same(false, str_contains($notice['PAYLOAD_JSON'], 'compradora@example.test'));
        Assert::same(false, str_contains($notice['PAYLOAD_JSON'], 'Dedicatoria'));
        return $notice;
    }

    private function snapshot(): array
    {
        return [
            'gift' => [
                'ID' => 77,
                'NOM_CURS' => 'Comunicacio assertiva',
                'CCURS' => 'COM',
                'NOMC' => 'Compradora Regal',
                'NIFC' => '55555555R',
                'MAILC' => 'compradora@example.test',
                'ADRECAC' => 'Carrer Regal 5',
                'POBLEC' => 'Barcelona',
                'CPC' => '08005',
                'CODI' => 'REGAL-77',
                'IMPORT' => '120.00',
                'FACT_REL' => 0,
                'ORIGEN' => 'Compradora Regal',
                'DESTI' => 'Destinatari Regal',
                'OBSERVACIONS' => 'Dedicatoria',
                'ESTIL' => 1,
                'DEDICATORIA' => 'Dedicatoria',
            ],
        ];
    }

    private function callbackPayload(string $dsOrder): array
    {
        return [
            'ds_order' => $dsOrder,
            'amount' => '120.00',
            'response_code' => '0000',
            'currency_code' => '978',
            'currency' => 'EUR',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA512_V2',
            'payload_hash' => hash('sha256', $dsOrder),
        ];
    }
}


final class RedsysGiftWorkerLegacyPdo extends \PDO
{
    public function __construct(private array $row)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysGiftWorkerLegacyStatement($this);
    }

    public function row(): array
    {
        return $this->row;
    }
}

final class RedsysGiftWorkerLegacyStatement extends \PDOStatement
{
    public function __construct(private RedsysGiftWorkerLegacyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->db->row();
    }
}
