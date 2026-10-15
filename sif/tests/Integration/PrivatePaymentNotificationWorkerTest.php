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

/** Integration tests never instantiate PHPMailer and never send real email. */
final class PrivatePaymentNotificationWorkerTest
{
    public function testTwoWorkerInstancesCannotDoubleSendSamePackReceipt(): void
    {
        $db = $this->fixture();
        $uuid = $this->enqueuePack($db, 'PACK_PAYMENT_CONFIRMED', 'PACK-ONCE');
        $smtp = $this->fake();
        $a = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        $b = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        Assert::same('SENT', $a['status']);
        Assert::same('SENT', $b['status']);
        Assert::same(1, $smtp->calls);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testTimeoutAndPostAcceptanceCrashAreNeverAutomaticallyResent(): void
    {
        foreach (['timeout', 'accepted_crash'] as $mode) {
            $db = $this->fixture();
            $uuid = $this->enqueuePack($db, 'PACK_PAYMENT_CONFIRMED', 'PACK-' . $mode);
            $smtp = $this->fake();
            $smtp->throwAfterHandoff = $mode === 'timeout';
            $smtp->acceptedThenCrashed = $mode === 'accepted_crash';
            $first = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
            $again = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
            Assert::same('AMBIGUOUS_REVIEW', $first['status']);
            Assert::same('SENDING', $again['status']);
            Assert::same(1, $smtp->calls);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        }
    }

    public function testDocumentPendingThenShaVerifiedReadySendsOnce(): void
    {
        $db = $this->fixture();
        $invoice = '11111111-1111-4111-8111-111111111111';
        $uuid = $this->enqueuePack($db, 'PACK_RECEIPT_CONFIRMED', 'PACK-PDF', $invoice);
        $root = sys_get_temp_dir() . '/sif-mail-' . bin2hex(random_bytes(8));
        if (!mkdir($root, 0700)) {
            throw new \RuntimeException('Cannot make synthetic PDF root');
        }
        $file = 'invoice.pdf';
        try {
            $smtp = $this->fake();
            $worker = $this->worker($smtp);
            $pending = $worker->processOne($db, $db, $uuid, $root, false);
            Assert::same('WAIT_DOCUMENT', $pending['status']);
            Assert::same(0, $smtp->calls);

            $db->exec(
                'CREATE TEMPORARY TABLE factura_documents (
                    ID INT AUTO_INCREMENT PRIMARY KEY, UUID_FACTURA CHAR(36),
                    TIPUS VARCHAR(20), PATH_FITXER VARCHAR(255),
                    HASH_FITXER CHAR(64), ESTAT VARCHAR(30)
                )'
            );
            $bytes = "%PDF-1.4\nSYNTHETIC FOR TESTS\n%%EOF\n";
            file_put_contents($root . '/' . $file, $bytes);
            $stmt = $db->prepare(
                'INSERT INTO factura_documents
                  (UUID_FACTURA,TIPUS,PATH_FITXER,HASH_FITXER,ESTAT)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$invoice, 'PDF', $file, hash('sha256', $bytes), 'READY']);
            $result = $worker->processOne($db, $db, $uuid, $root, true);
            Assert::same('SENT', $result['status']);
            Assert::same(1, $smtp->calls);
            $again = $worker->processOne($db, $db, $uuid, $root, true);
            Assert::same('SENT', $again['status']);
            Assert::same(1, $smtp->calls);
        } finally {
            @unlink($root . '/' . $file);
            @rmdir($root);
        }
    }

    public function testGiftPurchaseIsDistinctFromGiftReservationAndRequiresPdf(): void
    {
        $db = $this->fixture();
        $db->exec('CREATE TEMPORARY TABLE regal (ID INT PRIMARY KEY, MAILC VARCHAR(180))');
        $db->exec("INSERT INTO regal VALUES (77, 'buyer@example.test')");
        $row = [
            'TEMPLATE_CODE' => 'GIFT_PAYMENT_CONFIRMED',
            'TEMPLATE_VERSION' => 'v1',
            'RECIPIENT_TYPE' => 'COMPRADOR',
            'RECIPIENT_HASH' => hash('sha256', 'buyer@example.test'),
            'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
            'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
            'UUID_NOTIFICATION' => '33333333-3333-4333-8333-333333333333',
            'PAYLOAD_JSON' => json_encode([
                'gift_id' => 77,
                'ds_order' => '770000000001',
                'num_visible' => 'A2026/77',
            ], JSON_THROW_ON_ERROR),
        ];
        $composer = new NotificationMailComposer();
        $needsDoc = $composer->prepare($db, $db, $row, '');
        Assert::same('WAIT_DOCUMENT', $needsDoc['reason']);

        $reservation = $row;
        $reservation['TEMPLATE_CODE'] = 'GIFT_RESERVATION_BUYER_CONFIRMATION';
        $blocked = false;
        try {
            $composer->prepare($db, $db, $reservation, '');
        } catch (\RuntimeException $error) {
            $blocked = true;
        }
        Assert::same(true, $blocked);
        Assert::same(false, str_contains((string) $row['PAYLOAD_JSON'], 'GIFT_SECRET'));
    }

    public function testDryRunAndCourseOwnershipLeaveOutboxUnchanged(): void
    {
        $db = $this->fixture();
        $pack = $this->enqueuePack($db, 'PACK_PAYMENT_CONFIRMED', 'PACK-DRY');
        $smtp = $this->fake();
        $preview = $this->worker($smtp)->processOne($db, $db, $pack, '', false);
        Assert::same('SIMULATED_READY', $preview['status']);

        $course = (new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db, [
            'idempotency_key' => 'TEST:course-owned-by-main',
            'template_code' => 'COURSE_PAYMENT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', 'buyer@example.test'),
            'correlation_id' => 'TEST:course-owned-by-main',
            'payload' => ['idpag' => 500],
        ]);
        $skip = $this->worker($smtp)->processOne($db, $db, $course['uuid_notification'], '', true);
        Assert::same('UNSUPPORTED_TEMPLATE_REVIEW', $skip['status']);
        Assert::same(0, $smtp->calls);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testManualRetryOnlyAfterProvenPreSmtpFailure(): void
    {
        $db = $this->fixture();
        $uuid = $this->enqueuePack($db, 'PACK_PAYMENT_CONFIRMED', 'PACK-RETRY');
        $smtp = $this->fake();
        $db->exec("UPDATE inscripcions SET CORREU = 'changed@example.test'");
        $first = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        Assert::same('FAILED_PRE_SEND', $first['status']);
        Assert::same(0, $smtp->calls);
        $db->exec("UPDATE inscripcions SET CORREU = 'buyer@example.test'");
        (new NotificationPreSendRetryService())->requeue($db, $uuid, 'admin.audit', 'ADDRESS_RECONCILED');
        $second = $this->worker($smtp)->processOne($db, $db, $uuid, '', true);
        Assert::same('SENT', $second['status']);
        Assert::same(1, $smtp->calls);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
    }

    public function testTwoSimultaneousCliWorkersClaimOneInnoDbRow(): void
    {
        if (!function_exists('proc_open')) {
            throw new \RuntimeException('proc_open is required for concurrent notification contract');
        }
        $db = $this->fixture();
        $uuid = $this->enqueuePack($db, 'PACK_PAYMENT_CONFIRMED', 'PACK-SIMULTANEOUS');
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

    public function testSqlClaimFenceAcrossIndependentPdoConnections(): void
    {
        $db1 = $this->fixture();
        $uuid = $this->enqueuePack($db1, 'PACK_PAYMENT_CONFIRMED', 'PACK-CLAIM');
        $db2 = TestDatabase::connect();
        $one = new NotificationOutboxDeliveryService(new UuidGenerator());
        $two = new NotificationOutboxDeliveryService(new UuidGenerator());
        $first = $one->claim($db1, $uuid);
        $second = $two->claim($db2, $uuid);
        Assert::same(true, $first['should_send']);
        Assert::same(false, $second['should_send']);
        Assert::same('AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW', $second['reason']);
    }

    private function fixture(): \PDO
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY, IDPAG INT NOT NULL, CORREU VARCHAR(180) NOT NULL
            )'
        );
        $db->exec("INSERT INTO inscripcions VALUES (25, 500, 'buyer@example.test')");
        $db->prepare(
            "INSERT INTO payment_transaction
                (UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                 IMPORT, DATA_MOVIMENT, DS_ORDER, PAYLOAD_HASH, ESTAT)
             VALUES (?, ?, 'CHARGE', 'REDSYS', 'PAY', '20.00', CURRENT_TIMESTAMP, ?, ?, 'CONFIRMED')"
        )->execute([
            '22222222-2222-4222-8222-222222222222',
            'TEST:PAYMENT:500',
            '770000000001',
            hash('sha256', 'synthetic-confirmed-receipt'),
        ]);
        return $db;
    }

    private function enqueuePack(\PDO $db, string $template, string $key, ?string $invoice = null): string
    {
        $payload = [
            'source_type' => 'PACK',
            'ds_order' => '770000000001',
            'idpag' => 500,
            'inscription_ids' => [25],
            'pack_title' => 'Formació pack',
            'receipt_amount' => '20.00',
        ];
        if ($template === 'PACK_RECEIPT_CONFIRMED') {
            $payload['invoice_allocations'] = [[
                'uuid_factura' => $invoice,
                'num_visible' => 'A-2026-25',
                'amount' => '20.00',
            ]];
        }
        $r = (new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db, [
            'idempotency_key' => 'TEST:' . $key,
            'template_code' => $template,
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', 'buyer@example.test'),
            'correlation_id' => 'REDSYS|770000000001',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
            'payload' => $payload,
        ]);
        return (string) $r['uuid_notification'];
    }

    private function worker(NotificationMailTransportInterface $mailer): PrivatePaymentNotificationWorker
    {
        return new PrivatePaymentNotificationWorker(
            new NotificationOutboxDeliveryService(new UuidGenerator()),
            new NotificationMailComposer(),
            $mailer
        );
    }

    private function fake(): NotificationMailTransportInterface
    {
        return new class implements NotificationMailTransportInterface {
            public int $calls = 0;
            public bool $throwAfterHandoff = false;
            public bool $acceptedThenCrashed = false;
            public function send(array $message, string $messageKey): string
            {
                $this->calls++;
                if ($this->throwAfterHandoff || $this->acceptedThenCrashed) {
                    throw new \RuntimeException('Simulated SMTP outcome unknown');
                }
                return 'fake-provider-250';
            }
        };
    }
}
