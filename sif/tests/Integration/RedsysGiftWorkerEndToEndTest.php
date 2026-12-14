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
use Prisma\Sif\Service\GiftCardCustody;
use Prisma\Sif\Service\PaidGiftCardService;
use Prisma\Sif\Service\NotificationMailComposer;
use Prisma\Sif\Service\NotificationMailTransportInterface;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker;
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
        $previous = getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED');
        try {
            putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=0');
            $this->exerciseCallbackAndReplay(false);
        } finally {
            putenv($previous === false ? 'SIF_REDSYS_GIFT_CUTOVER_ENABLED' : 'SIF_REDSYS_GIFT_CUTOVER_ENABLED=' . $previous);
        }
    }

    public function testGiftCallbackRetriesAfterOutboxInsertFailsPostCommit(): void
    {
        $this->exerciseCallbackAndReplay(true);
    }

    public function testDrainingGiftIntentWithoutBankDateRequiresReconciliationAfterFiscalCommit(): void
    {
        $previous = getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED');
        try {
            putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=0');
            $this->exerciseCallbackAndReplay(false, false, true);
        } finally {
            putenv($previous === false ? 'SIF_REDSYS_GIFT_CUTOVER_ENABLED' : 'SIF_REDSYS_GIFT_CUTOVER_ENABLED=' . $previous);
        }
    }

    private function exerciseCallbackAndReplay(bool $failFirstEnqueue, bool $differentFiscalRecipient = false, bool $missingBankDate = false): array
    {
        $db = TestDatabase::fresh();
        $dsOrder = '770000000101';

        $confirmation = ['billing_confirmation' => [
            'billing' => $differentFiscalRecipient ? [
                'name' => 'Entitat Facturable', 'nif' => 'B12345678',
                'address' => 'Carrer Fiscal 10', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona',
                'country' => 'ES', 'email' => 'factures@example.org',
            ] : [
                'name' => 'Compradora Regal', 'nif' => '55555555R',
                'address' => 'Carrer Regal 5', 'cp' => '08005', 'city' => 'Barcelona',
                'province' => 'Barcelona', 'country' => 'ES', 'email' => 'compradora@example.test',
            ],
            'payer' => ['name' => 'Persona Pagadora', 'document' => '12345678Z', 'source' => 'PAY_CHECKOUT_DECLARED'],
            'confirmed_at' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'gift_scope' => ['gift_id' => 77, 'amount' => '120.00', 'code_sha256' => hash('sha256', 'REGAL-77')],
        ]];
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
            ] + $confirmation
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

        $callbackPayload = $this->callbackPayload($dsOrder, $missingBankDate);
        $firstCallback = $callback->receiveCallback($db, $callbackPayload, true);
        $duplicateCallback = $callback->receiveCallback($db, $callbackPayload, true);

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

        if ($missingBankDate) {
            // The invoice and CHARGE commit first; a missing date must never
            // become a legacy fallback just because the cutover is OFF.
            foreach ([1, 2] as $attempt) {
                $error = Assert::throws(SifException::class, static function () use ($handler, $db, $dsOrder, $frozen): void {
                    $handler->issueFromIntentSnapshot($db, $dsOrder, $frozen);
                }, 409);
                Assert::same('Original gift bank purchase date unavailable; reconciliation required', $error->getMessage());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM notification_outbox WHERE TEMPLATE_CODE='GIFT_PAYMENT_CONFIRMED'")->fetchColumn());
            }
            return [$db, []];
        }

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
        $paidDate = $db->query('SELECT DATA_MOVIMENT FROM payment_transaction')->fetchColumn();
        $expectedExpiry = \Prisma\Sif\Service\GiftValidityPolicy::expiryFromMovement($paidDate);
        Assert::same($expectedExpiry, $first['gift_entitlement']['expires_at']);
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
        Assert::same($expectedExpiry, substr((string) $second['gift_entitlement']['expires_at'], 0, 19));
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
        return [$db, $replayedNotice];
    }

    public function testLegacyGiftReceiptDrainsWithCutoverOffWithoutDowngrade(): void
    {
        $env = [
            'SIF_ENV' => 'development',
            'SIF_REDSYS_GIFT_CUTOVER_ENABLED' => '0',
            'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED' => '0',
            'SIF_POSTPAYMENT_GIFT_SMTP_ENABLED' => '0',
            'SIF_GIFT_CARD_RECOVERY_ENABLED' => '0',
            'SIF_NOTIFICATION_SMTP_ENABLED' => '1',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
            'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
            'WEB_DEV_SMTP_MODE' => 'redirect',
            'WEB_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
        ];
        $previous = [];
        $root = sys_get_temp_dir() . '/gift-legacy-mail-' . bin2hex(random_bytes(12));
        if (!mkdir($root, 0700)) throw new \RuntimeException('Cannot create private test root');
        try {
            foreach ($env as $key => $value) {
                $previous[$key] = getenv($key);
                putenv($key . '=' . $value);
            }
            // Real committed fixtures, isolated MySQL, synthetic SMTP only.
            foreach ([true, false] as $hasCutoverEvidence) {
                // Destructive fixture setup must run with SIF_ENV=test.
                putenv('SIF_ENV=test');
                [$db, $row] = $this->exerciseCallbackAndReplay(false, $hasCutoverEvidence);
                // Only the synthetic SMTP worker uses the DEV delivery policy.
                putenv('SIF_ENV=development');
                $legacy = new RedsysGiftWorkerLegacyPdo($this->snapshot()['gift']);
                $uuid = $row['UUID_NOTIFICATION'];
                $invoice = $row['UUID_FACTURA'];
                $db->exec('CREATE TEMPORARY TABLE factura_documents (
                    ID INT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36), TIPUS VARCHAR(20),
                    STORAGE_REF VARCHAR(255), PATH_FITXER VARCHAR(255), HASH_FITXER CHAR(64), ESTAT VARCHAR(30))');
                $bytes = "%PDF-1.4\nsynthetic legacy invoice\n%%EOF\n";
                file_put_contents($root . '/invoice.pdf', $bytes);
                $db->prepare('INSERT INTO factura_documents (UUID_FACTURA,TIPUS,STORAGE_REF,HASH_FITXER,ESTAT) VALUES (?,?,?,?,?)')
                    ->execute([$invoice, 'PDF', 'invoice.pdf', hash('sha256', $bytes), 'READY']);
                $transport = new class implements NotificationMailTransportInterface {
                    public array $messages = [];
                    public function send(array $message, string $messageKey): string {
                        $this->messages[] = $message;
                        return 'synthetic-provider-250';
                    }
                };
                $delivery = new NotificationOutboxDeliveryService(new UuidGenerator());
                $composer = new NotificationMailComposer();
                $worker = new PrivatePaymentNotificationWorker($delivery, $composer, $transport);
                $dedicated = new PrivatePaymentNotificationWorker(
                    $delivery, $composer, $transport, PrivatePaymentNotificationWorker::GIFT_RECEIPT_CODES
                );
                Assert::throws(\LogicException::class, fn() => $dedicated->runBatch($db, $legacy, $root, 1, true));
                Assert::throws(\LogicException::class, fn() => $dedicated->processOne($db, $legacy, $uuid, $root, true));
                if ($hasCutoverEvidence) {
                    // A frozen confirmation is not legacy just because a flag
                    // is OFF; no composer, delivery attempt or SMTP mutation.
                    Assert::same('GIFT_SMTP_DISABLED', $worker->processOne($db, $legacy, $uuid, $root, true)['status']);
                    Assert::same([], $worker->runBatch($db, $legacy, $root, 1, true));
                    Assert::same('PENDING', $db->query("SELECT STATUS FROM notification_outbox WHERE TEMPLATE_CODE='GIFT_PAYMENT_CONFIRMED'")->fetchColumn());
                    Assert::same(0, count($transport->messages));
                    Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
                } else {
                    Assert::same('SIMULATED_READY', $worker->processOne($db, $legacy, $uuid, $root, false)['status']);
                    Assert::same(0, count($transport->messages));
                    Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
                    $sent = $worker->runBatch($db, $legacy, $root, 1, true);
                    Assert::same(1, count($sent));
                    Assert::same('SENT', $sent[0]['status']);
                    Assert::same('SENT', $worker->processOne($db, $legacy, $uuid, $root, true)['status']);
                    Assert::same([], $worker->runBatch($db, $legacy, $root, 1, true));
                    Assert::same(1, count($transport->messages));
                    Assert::same([['name' => 'factura-' . $invoice . '.pdf', 'bytes' => $bytes]], $transport->messages[0]['attachments']);
                    Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
                }
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());
                $db->exec('DROP TEMPORARY TABLE factura_documents');
            }
        } finally {
            foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
            if (is_file($root . '/invoice.pdf')) unlink($root . '/invoice.pdf');
            rmdir($root);
        }
    }

    public function testGiftComposerAndWorkerKeepFiscalAndCommercialAttachmentsSeparate(): void
    {
        $this->exerciseGiftDelivery(false, false);
        $this->exerciseGiftDelivery(true, false);
    }

    public function testGiftTransportUncertainOutcomeDoesNotResend(): void
    {
        $this->exerciseGiftDelivery(true, true);
    }

    public function testGiftResendAcrossConnectionsKeepsOneCommandAndOneDispatch(): void
    {
        $this->exerciseGiftDelivery(true, false, true);
    }

    private function exerciseGiftDelivery(bool $differentFiscalRecipient, bool $uncertain, bool $resend = false): void
    {
        // Create the real fiscal snapshot, CHARGE, entitlement and outbox in
        // the guarded local MySQL test database before changing worker gates.
        [$db, $row] = $this->exerciseCallbackAndReplay(false, $differentFiscalRecipient);
        // Connect before switching the process to synthetic DEV worker gates.
        $competitor = $resend ? TestDatabase::connect() : null;
        $legacy = new RedsysGiftWorkerLegacyPdo($this->snapshot()['gift']);
        $uuid = $row['UUID_NOTIFICATION'];
        $invoice = $row['UUID_FACTURA'];
        $root = sys_get_temp_dir() . '/gift-mail-e2e-' . bin2hex(random_bytes(12));
        if (!mkdir($root, 0700)) throw new \RuntimeException('Cannot create private test root');
        $env = [
            'SIF_ENV' => 'development', 'SIF_REDSYS_GIFT_CUTOVER_ENABLED' => '1',
            'SIF_POSTPAYMENT_GIFT_SMTP_ENABLED' => '1', 'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED' => '1',
            'SIF_NOTIFICATION_SMTP_ENABLED' => '1', 'SIF_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
            'WEB_DEV_SMTP_MODE' => 'redirect', 'WEB_DEV_SMTP_TEST_RECIPIENT' => 'qa@example.test',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
            'SIF_GIFT_CARD_RECOVERY_ENABLED' => '1', 'SIF_GIFT_CARD_RESEND_ROLES' => '20',
        ];
        $previous = [];
        try {
            foreach ($env as $key => $value) { $previous[$key] = getenv($key); putenv($key . '=' . $value); }
            // Shadow only document metadata; fiscal ALTA and all purchase
            // identities remain real. PDFs are synthetic, never legal invoices.
            $db->exec('CREATE TEMPORARY TABLE factura_documents (
                ID INT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36), TIPUS VARCHAR(20),
                STORAGE_REF VARCHAR(255), PATH_FITXER VARCHAR(255), HASH_FITXER CHAR(64), ESTAT VARCHAR(30))');
            $composer = new NotificationMailComposer();
            Assert::same($differentFiscalRecipient ? 'SEPARATE_REQUIRED' : 'BUYER_SCOPE',
                $composer->giftFiscalDeliveryScope($db, $invoice, $row['RECIPIENT_HASH']));
            Assert::throws(\RuntimeException::class, fn() => $composer->giftFiscalDeliveryScope($db, $invoice, 'invalid'));
            $invoiceBytes = "%PDF-1.4\nsynthetic invoice\n%%EOF\n";
            $cardBytes = "%PDF-1.4\nsynthetic gift REGAL-77\n%%EOF\n";
            if (!$differentFiscalRecipient) {
                Assert::same('WAIT_DOCUMENT', $composer->prepare($db, $legacy, $row, $root)['reason']);
            }
            file_put_contents($root . '/invoice.pdf', $invoiceBytes);
            $db->prepare('INSERT INTO factura_documents (UUID_FACTURA,TIPUS,STORAGE_REF,HASH_FITXER,ESTAT) VALUES (?,?,?,?,?)')
                ->execute([$invoice, 'PDF', 'invoice.pdf', hash('sha256', $invoiceBytes), 'READY']);
            // Dry-run is read-only even when the fiscal PDF is ready.
            Assert::same('WAIT_DOCUMENT', $composer->prepare($db, $legacy, $row, $root)['reason']);
            Assert::same(false, is_dir($root . '/targetes-regal'));
            $card = (new PaidGiftCardService(new GiftCardCustody($root, dirname(__DIR__, 2) . '/public')))->prepare(
                $db, $uuid, 'compradora@example.test', static function (array $fields) use ($cardBytes): string {
                    Assert::same('REGAL-77', $fields['code']);
                    Assert::same('estil-1', $fields['style']);
                    Assert::same('Dedicatoria', $fields['dedication']);
                    return $cardBytes;
                }
            );
            Assert::same(hash('sha256', $cardBytes), $card['hash']);
            $mail = $composer->prepare($db, $legacy, $row, $root);
            Assert::same(true, $mail['ready']);
            Assert::same('compradora@example.test', $mail['to']);
            Assert::same(false, $mail['archive_payment_copy']);
            Assert::same(false, str_contains($mail['subject'] . $mail['text'] . $mail['html'], 'REGAL-77'));
            $expected = $differentFiscalRecipient ? [] : [['name' => 'factura-' . $invoice . '.pdf', 'bytes' => $invoiceBytes]];
            $expected[] = ['name' => 'targeta-regal.pdf', 'bytes' => $cardBytes];
            Assert::same($expected, $mail['attachments']);
            // Changed buyer must fail closed even with both documents ready.
            $changed = $this->snapshot()['gift']; $changed['MAILC'] = 'changed@example.test';
            Assert::throws(\RuntimeException::class, fn() => $composer->prepare($db, new RedsysGiftWorkerLegacyPdo($changed), $row, $root));
            $transport = new class($uncertain) implements NotificationMailTransportInterface {
                public int $calls = 0;
                public array $messages = [];
                public ?\Closure $duringSend = null;
                public function __construct(private bool $uncertain) {}
                public function send(array $message, string $messageKey): string {
                    ++$this->calls;
                    $this->messages[] = $message;
                    if ($this->duringSend !== null) {
                        ($this->duringSend)();
                    }
                    if ($this->uncertain) throw new \RuntimeException('Synthetic uncertain SMTP outcome');
                    return 'synthetic-provider-250';
                }
            };
            $worker = new PrivatePaymentNotificationWorker(new NotificationOutboxDeliveryService(new UuidGenerator()),
                $composer, $transport, PrivatePaymentNotificationWorker::GIFT_RECEIPT_CODES);
            Assert::same('SIMULATED_READY', $worker->processOne($db, $legacy, $uuid, $root, false)['status']);
            Assert::same(0, $transport->calls);
            Assert::same($uncertain ? 'AMBIGUOUS_REVIEW' : 'SENT', $worker->processOne($db, $legacy, $uuid, $root, true)['status']);
            Assert::same($uncertain ? 'SENDING' : 'SENT', $worker->processOne($db, $legacy, $uuid, $root, true)['status']);
            Assert::same(1, $transport->calls);
            // Assert outside the transport: assertion failures inside send()
            // would otherwise be misclassified as the expected SMTP ambiguity.
            Assert::same($expected, $transport->messages[0]['attachments']);
            Assert::same('compradora@example.test', $transport->messages[0]['to']);
            Assert::same(false, $transport->messages[0]['archive_payment_copy']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());

            if ($resend) {
                Assert::notSame((string)$db->query('SELECT CONNECTION_ID()')->fetchColumn(),
                    (string)$competitor->query('SELECT CONNECTION_ID()')->fetchColumn());
                $recovery = new \Prisma\Sif\Service\GiftCardRecoveryService(
                    new PaidGiftCardService(new GiftCardCustody($root, dirname(__DIR__, 2).'/public')),
                    new NotificationOutboxRepository(new UuidGenerator()),
                    new \Prisma\Sif\Repository\SifAuditEventRepository()
                );
                $uuids = new UuidGenerator();
                $actor = ['source_channel'=>'INTERNAL_API', 'request_id'=>$uuids->generate(),
                    'actor_id'=>'qa-resend-operator', 'roles'=>['20','INTRANET_GIFT_CARD_RESEND_GRANTED']];
                $command = ['action'=>'resend','gift_id'=>77,'command_id'=>$uuids->generate(),
                    'confirmation'=>'RESEND_ORIGINAL_GIFT_CARD'];
                $first = $recovery->execute($db,$legacy,$actor,$command);
                $actor['request_id']=$uuids->generate();
                $replay = $recovery->execute($competitor,$legacy,$actor,$command);
                Assert::same($first['uuid_notification'],$replay['uuid_notification']);
                Assert::same(true,$replay['idempotency_reused']);
                $foreign = $actor; $foreign['actor_id']='qa-other-operator';
                Assert::throws(SifException::class, fn()=> $recovery->execute($competitor,$legacy,$foreign,$command),409);
                $second = $command; $second['command_id']=$uuids->generate();
                Assert::throws(SifException::class, fn()=> $recovery->execute($competitor,$legacy,$actor,$second),409);
                Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM notification_outbox WHERE TEMPLATE_CODE='GIFT_CARD_RESEND'")->fetchColumn());
                Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='GIFT_CARD_RESEND_ENQUEUE' AND RESULT='SUCCEEDED'")->fetchColumn());

                // Interleave worker 2 while worker 1 is inside synthetic SMTP,
                // after the durable SENDING claim but before its completion.
                $observed = null;
                $blocked = null;
                $transport->duringSend = function () use (&$observed,&$blocked,$worker,$competitor,$legacy,$first,$root,$recovery,$actor,$second): void {
                    $observed = $worker->processOne($competitor,$legacy,$first['uuid_notification'],$root,true);
                    try {
                        $recovery->execute($competitor,$legacy,$actor,$second);
                    } catch (SifException $e) { $blocked = $e->getCode(); }
                };
                $sent = $worker->processOne($db,$legacy,$first['uuid_notification'],$root,true);
                $transport->duringSend = null;
                Assert::same('SENT',$sent['status']);
                Assert::same('SENDING',$observed['status'] ?? null);
                Assert::same(409,$blocked);
                Assert::same(2,$transport->calls); // original plus exactly one resend
                Assert::same([['name'=>'targeta-regal.pdf','bytes'=>$cardBytes]],$transport->messages[1]['attachments']);
                Assert::same('SENT',$worker->processOne($competitor,$legacy,$first['uuid_notification'],$root,true)['status']);
                Assert::same(2,$transport->calls);
                Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
                Assert::same(1,(int)$db->query("SELECT IS_FREE_LOCK('uc017_recovery_77')")->fetchColumn());
                $next = $recovery->execute($competitor,$legacy,$actor,$second);
                Assert::notSame($first['uuid_notification'],$next['uuid_notification']);
                Assert::same('PENDING',$next['status']);
            }

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_entitlement')->fetchColumn());
        } finally {
            foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname()); else unlink($entry->getPathname());
            }
            rmdir($root);
        }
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

    private function callbackPayload(string $dsOrder, bool $missingBankDate = false): array
    {
        // A reproducible signed-envelope fixture, not a callback-arrival date.
        $date = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid'));
        $fields = ['Ds_Order' => $dsOrder];
        if (!$missingBankDate) {
            $fields['Ds_Date'] = rawurlencode($date->format('d/m/Y'));
            $fields['Ds_Hour'] = '00%3A00';
        }
        $encoded = base64_encode(json_encode($fields, JSON_THROW_ON_ERROR));
        return [
            'ds_order' => $dsOrder,
            'amount' => '120.00',
            'response_code' => '0000',
            'currency_code' => '978',
            'currency' => 'EUR',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA512_V2',
            'payload_hash' => hash('sha256', $encoded),
            'redsys' => ['merchant_parameters' => $encoded],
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

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === \PDO::ATTR_ERRMODE) return \PDO::ERRMODE_EXCEPTION;
        throw new \LogicException('Unexpected legacy fixture attribute');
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

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return [$this->db->row()];
    }

    public function errorCode(): ?string
    {
        return '00000';
    }
}
