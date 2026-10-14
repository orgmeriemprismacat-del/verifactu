<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\NotificationMailComposer;
use Prisma\Sif\Service\NotificationMailTransportInterface;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPreSendRetryService;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Every test runs with a FAKE SMTP adapter. No mail can leave the test process.
 * Uses only the isolated sif_test* MySQL connection mandated by TestDatabase.
 */
final class PrivatePaymentNotificationWorkerTest
{
    public function testTwoWorkersOnlyAcceptOneSmtpHandoff(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $smtp = $this->fakeSmtp();
        $one = $this->worker($smtp);
        $two = $this->worker($smtp);

        $first = $one->processOne($db, $db, $uuid, '', true);
        $second = $two->processOne($db, $db, $uuid, '', true);

        Assert::same('SENT', $first['status']);
        Assert::same('SENT', $second['status']);
        Assert::same(1, $smtp->calls);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testTwoIndependentMysqlConnectionsCannotClaimSameNotice(): void
    {
        $db1 = $this->reservationFixture();
        $uuid = $this->reservation($db1);
        $db2 = TestDatabase::connect();
        $worker1Gate = new NotificationOutboxDeliveryService(new UuidGenerator());
        $worker2Gate = new NotificationOutboxDeliveryService(new UuidGenerator());

        $first = $worker1Gate->claim($db1, $uuid);
        $second = $worker2Gate->claim($db2, $uuid);
        Assert::same(true, $first['should_send']);
        Assert::same(false, $second['should_send']);
        Assert::same('AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW', $second['reason']);
        $worker1Gate->complete($db1, $uuid, (string) $first['uuid_delivery_attempt'], true, 'fake-smtp-250');
        $after = $worker2Gate->claim($db2, $uuid);
        Assert::same(false, $after['should_send']);
        Assert::same('ALREADY_SENT', $after['reason']);
        Assert::same(1, (int) $db2->query(
            'SELECT COUNT(*) FROM notification_delivery_attempt'
        )->fetchColumn());
    }

    public function testTwoSimultaneousCliWorkersClaimOneInnoDbRow(): void
    {
        if (!function_exists('proc_open')) {
            throw new \RuntimeException('proc_open is required for concurrent notification contract');
        }
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $barrier = sys_get_temp_dir() . '/sif-notify-concurrency-' . bin2hex(random_bytes(8));
        if (!mkdir($barrier, 0700)) {
            throw new \RuntimeException('Cannot create concurrency barrier');
        }
        $workers = [];
        try {
            foreach (['A', 'B'] as $name) {
                $pipes = [];
                $process = proc_open(
                    [
                        PHP_BINARY,
                        dirname(__DIR__) . '/Support/ConcurrentNotificationClaimWorker.php',
                        $barrier,
                        $uuid,
                        $name,
                    ],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes
                );
                if (!is_resource($process)) {
                    throw new \RuntimeException('Cannot start concurrent notification worker');
                }
                fclose($pipes[0]);
                $workers[] = ['process' => $process, 'pipes' => $pipes];
            }
            $deadline = microtime(true) + 15;
            while (!(is_file($barrier . '/ready-A') && is_file($barrier . '/ready-B'))) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Concurrent notification test readiness timed out');
                }
                usleep(10000);
            }
            touch($barrier . '/go');
            $results = [];
            foreach ($workers as $worker) {
                $stdout = stream_get_contents($worker['pipes'][1]);
                $stderr = stream_get_contents($worker['pipes'][2]);
                fclose($worker['pipes'][1]);
                fclose($worker['pipes'][2]);
                if (proc_close($worker['process']) !== 0) {
                    throw new \RuntimeException('Concurrent claim child failed: ' . $stderr);
                }
                $result = json_decode((string) $stdout, true);
                if (!is_array($result)) {
                    throw new \RuntimeException('Concurrent claim child returned no JSON');
                }
                $results[] = $result;
            }
            $workers = [];
            $claims = array_filter($results, static fn(array $row): bool =>
                ($row['should_send'] ?? false) === true
            );
            Assert::same(1, count($claims));
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM notification_delivery_attempt'
            )->fetchColumn());
        } finally {
            foreach ($workers as $worker) {
                foreach ($worker['pipes'] as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                if (is_resource($worker['process'])) {
                    proc_terminate($worker['process']);
                    proc_close($worker['process']);
                }
            }
            foreach (['ready-A', 'ready-B', 'go'] as $file) {
                @unlink($barrier . '/' . $file);
            }
            @rmdir($barrier);
        }
    }

    public function testTimeoutIsAmbiguousAndNeverAutomaticallyResent(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $smtp = $this->fakeSmtp();
        $smtp->throwAfterHandoff = true;
        $first = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        $second = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);

        Assert::same('AMBIGUOUS_REVIEW', $first['status']);
        Assert::same('SENDING', $second['status']);
        Assert::same(1, $smtp->calls);
        Assert::same('SENDING', (string) $db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
    }

    public function testCrashAfterProviderAcceptanceRemainsReviewOnly(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $smtp = $this->fakeSmtp();
        $smtp->acceptedThenCrashed = true;
        $first = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        $afterRestart = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);

        Assert::same('AMBIGUOUS_REVIEW', $first['status']);
        Assert::same('SENDING', $afterRestart['status']);
        Assert::same(1, $smtp->calls);
        Assert::same(1, $smtp->accepted);
    }

    public function testPendingFiscalDocumentDoesNotClaimOrSend(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('CREATE TEMPORARY TABLE inscripcions (ID INT, IDPAG INT, CORREU VARCHAR(180))');
        $db->exec("INSERT INTO inscripcions VALUES (25, 500, 'buyer@example.test')");
        $uuid = $this->enqueue($db, 'PACK_RECEIPT_CONFIRMED', 'pack-wait', [
            'idpag' => 500,
            'inscription_ids' => [25],
            'pack_title' => 'Pack docent',
            'receipt_amount' => '20.00',
            'invoice_allocations' => [[
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'num_visible' => 'A-25',
                'amount' => '20.00',
            ]],
        ], 'buyer@example.test');
        $smtp = $this->fakeSmtp();
        $result = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);

        Assert::same('WAIT_DOCUMENT', $result['status']);
        Assert::same(0, $smtp->calls);
        Assert::same('PENDING', (string) $db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
    }

    public function testDocumentReadyAfterPendingReleasesOnceAndChecksSha256(): void
    {
        $db = TestDatabase::fresh();
        $db->exec('CREATE TEMPORARY TABLE inscripcions (ID INT, IDPAG INT, CORREU VARCHAR(180))');
        $db->exec("INSERT INTO inscripcions VALUES (25, 500, 'buyer@example.test')");
        $db->exec(
            'CREATE TEMPORARY TABLE factura_documents (
                ID INT AUTO_INCREMENT PRIMARY KEY,
                UUID_FACTURA CHAR(36),
                TIPUS VARCHAR(20),
                PATH_FITXER VARCHAR(255),
                HASH_FITXER CHAR(64),
                ESTAT VARCHAR(20)
            )'
        );
        $invoiceUuid = '11111111-1111-4111-8111-111111111111';
        $uuid = $this->enqueue($db, 'PACK_RECEIPT_CONFIRMED', 'pack-doc-ready', [
            'idpag' => 500,
            'inscription_ids' => [25],
            'pack_title' => 'Pack docent',
            'receipt_amount' => '20.00',
            'invoice_allocations' => [[
                'uuid_factura' => $invoiceUuid,
                'num_visible' => 'A-25',
                'amount' => '20.00',
            ]],
        ], 'buyer@example.test');

        $directory = sys_get_temp_dir() . '/sif-notification-test-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            throw new \RuntimeException('Could not create fake PDF directory');
        }
        $filename = 'factura-test.pdf';
        $bytes = "%PDF-1.4\nFISCAL TEST ONLY\n%%EOF\n";
        try {
            $smtp = $this->fakeSmtp();
            $worker = $this->worker($smtp);
            $pending = $worker->processOne($db, $db, $uuid, $directory, false);
            Assert::same('WAIT_DOCUMENT', $pending['status']);
            Assert::same(0, $smtp->calls);

            file_put_contents($directory . '/' . $filename, $bytes);
            $insert = $db->prepare(
                'INSERT INTO factura_documents
                   (UUID_FACTURA, TIPUS, PATH_FITXER, HASH_FITXER, ESTAT)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([$invoiceUuid, 'PDF', $filename, hash('sha256', $bytes), 'READY']);
            $success = $worker->processOne($db, $db, $uuid, $directory, true);
            $duplicate = $worker->processOne($db, $db, $uuid, $directory, true);
            Assert::same('SENT', $success['status']);
            Assert::same('SENT', $duplicate['status']);
            Assert::same(1, $smtp->calls);
        } finally {
            @unlink($directory . '/' . $filename);
            @rmdir($directory);
        }
    }

    public function testGiftPurchaseAndReservationRenderDifferentMessages(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $repo = new NotificationOutboxRepository(new UuidGenerator());
        $reserved = $repo->findByIdempotencyKey($db, 'TEST:reservation');
        $composer = new NotificationMailComposer();
        $reservation = $composer->prepare($db, $db, $reserved, '');
        $purchase = $composer->prepare($db, $db, [
            'TEMPLATE_CODE' => 'GIFT_PAYMENT_CONFIRMED',
            'TEMPLATE_VERSION' => 'v1',
            'RECIPIENT_HASH' => hash('sha256', 'buyer@example.test'),
            'PAYLOAD_JSON' => json_encode(['gift_id' => 20, 'num_visible' => 'A-2026-001']),
            'UUID_FACTURA' => null,
        ], '');

        Assert::same(true, $reservation['ready']);
        Assert::same(true, $purchase['ready']);
        Assert::same(true, $reservation['subject'] !== $purchase['subject']);
        Assert::same(true, str_contains($reservation['text'], 'no confirma cap pagament'));
        Assert::same(true, str_contains($purchase['text'], 'compra no equival al bescanvi'));
    }

    public function testNextAttemptAtUsesMadridClockForUtcMysqlHosts(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        // Write an explicit Madrid wall clock timestamp; host SQL timezone can
        // differ from PHP runtime, especially during daylight saving time.
        $future = (new \DateTimeImmutable(
            'now', new \DateTimeZone('Europe/Madrid')
        ))->modify('+10 minutes')->format('Y-m-d H:i:s.u');
        $stmt = $db->prepare(
            'UPDATE notification_outbox SET NEXT_ATTEMPT_AT = ?
             WHERE UUID_NOTIFICATION = ?'
        );
        $stmt->execute([$future, $uuid]);
        $smtp = $this->fakeSmtp();
        $worker = $this->worker($smtp);
        Assert::same([], $worker->runBatch($db, $db, '', 25, false));
        $notDue = $worker->processOne($db, $db, $uuid, '', false);
        Assert::same('NOT_DUE', $notDue['status']);
        Assert::same(0, $smtp->calls);
        $stmt = $db->prepare(
            'UPDATE notification_outbox SET NEXT_ATTEMPT_AT = NULL
             WHERE UUID_NOTIFICATION = ?'
        );
        $stmt->execute([$uuid]);
        $nowDue = $worker->processOne($db, $db, $uuid, '', false);
        Assert::same('SIMULATED_READY', $nowDue['status']);
    }

    public function testDryRunDoesNotClaimOrSend(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $smtp = $this->fakeSmtp();
        $result = $this->worker($smtp)->processOne($db, $db, $uuid, '', false);
        Assert::same('SIMULATED_READY', $result['status']);
        Assert::same(0, $smtp->calls);
        Assert::same('PENDING', (string) $db->query('SELECT STATUS FROM notification_outbox')->fetchColumn());
    }

    public function testOperatorCanRetryOnlyVerifiedPreSmtpFailure(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $db->exec("UPDATE regal SET MAILC = 'changed@example.test'");
        $smtp = $this->fakeSmtp();

        $failed = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        Assert::same('FAILED_PRE_SEND', $failed['status']);
        Assert::same(0, $smtp->calls);

        $db->exec("UPDATE regal SET MAILC = 'buyer@example.test'");
        $requeued = (new NotificationPreSendRetryService())
            ->requeue($db, $uuid, 'worker.admin', 'ADDRESS_RECONCILED');
        Assert::same('PENDING', $requeued['status']);
        $result = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        Assert::same('SENT', $result['status']);
        Assert::same(1, $smtp->calls);
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM notification_delivery_attempt'
        )->fetchColumn());
    }

    public function testManualRetryRejectsAnyPriorAcceptedOrAmbiguousAttempt(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $db->exec("UPDATE regal SET MAILC = 'changed@example.test'");
        $smtp = $this->fakeSmtp();
        $failed = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        Assert::same('FAILED_PRE_SEND', $failed['status']);
        $attempt = (new UuidGenerator())->generate();
        $stmt = $db->prepare(
            "INSERT INTO notification_delivery_attempt
             (UUID_DELIVERY_ATTEMPT, UUID_NOTIFICATION, ATTEMPT_NO, CHANNEL,
              STATUS, STARTED_AT)
             VALUES (?, ?, 2, 'SMTP', 'SENT', CURRENT_TIMESTAMP(6))"
        );
        $stmt->execute([$attempt, $uuid]);

        $rejected = false;
        try {
            (new NotificationPreSendRetryService())
                ->requeue($db, $uuid, 'worker.admin', 'ADDRESS_RECONCILED');
        } catch (\RuntimeException $error) {
            $rejected = true;
        }
        Assert::same(true, $rejected);
        Assert::same(0, $smtp->calls);
    }

    public function testOperatorCannotRequeueSmtpTimeoutAsKnownFailure(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $smtp = $this->fakeSmtp();
        $smtp->throwAfterHandoff = true;
        $this->worker($smtp)->processOne($db, $db, $uuid, '', true);

        $rejected = false;
        try {
            (new NotificationPreSendRetryService())
                ->requeue($db, $uuid, 'worker.admin', 'SMTP_TIMEOUT');
        } catch (\RuntimeException $error) {
            $rejected = true;
        }
        Assert::same(true, $rejected);
        Assert::same(1, $smtp->calls);
    }

    public function testLegacyGiftSmtpOwnerCannotBeStolenWithoutCutover(): void
    {
        $db = $this->reservationFixture();
        $uuid = $this->reservation($db);
        $smtp = $this->fakeSmtp();
        $worker = new PrivatePaymentNotificationWorker(
            new NotificationOutboxDeliveryService(new UuidGenerator()),
            new NotificationMailComposer(),
            $smtp
        );
        $result = $worker->processOne($db, $db, $uuid, '', true);
        Assert::same('LEGACY_GIFT_DELIVERY_OWNER', $result['status']);
        Assert::same(0, $smtp->calls);
    }

    private function reservationFixture(): \PDO
    {
        $db = TestDatabase::fresh();
        $db->exec('CREATE TEMPORARY TABLE regal (ID INT, MAILC VARCHAR(180))');
        $db->exec("INSERT INTO regal VALUES (20, 'buyer@example.test')");
        return $db;
    }

    private function reservation(\PDO $db): string
    {
        return $this->enqueue($db, 'GIFT_RESERVATION_BUYER_CONFIRMATION', 'reservation', [
            'gift_id' => 20,
            'course_title' => 'Formació docent',
        ], 'buyer@example.test');
    }

    private function enqueue(\PDO $db, string $code, string $key, array $payload, string $email): string
    {
        $queued = (new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db, [
            'idempotency_key' => 'TEST:' . $key,
            'template_code' => $code,
            'template_version' => 'v1',
            'recipient_type' => 'COMPRADOR',
            'recipient_hash' => hash('sha256', $email),
            'correlation_id' => 'TEST:' . $key,
            'payload' => $payload,
        ]);
        return (string) $queued['uuid_notification'];
    }

    private function worker(NotificationMailTransportInterface $smtp): PrivatePaymentNotificationWorker
    {
        return new PrivatePaymentNotificationWorker(
            new NotificationOutboxDeliveryService(new UuidGenerator()),
            new NotificationMailComposer(),
            $smtp,
            true
        );
    }

    private function fakeSmtp(): NotificationMailTransportInterface
    {
        return new class implements NotificationMailTransportInterface {
            public int $calls = 0;
            public int $accepted = 0;
            public bool $throwAfterHandoff = false;
            public bool $acceptedThenCrashed = false;

            public function send(array $message, string $messageKey): string
            {
                $this->calls++;
                if ($this->acceptedThenCrashed) {
                    $this->accepted++;
                    throw new \RuntimeException('Simulated process failure after SMTP 250');
                }
                if ($this->throwAfterHandoff) {
                    throw new \RuntimeException('Simulated SMTP timeout after handoff');
                }
                $this->accepted++;
                return 'fake-accepted';
            }
        };
    }
}
