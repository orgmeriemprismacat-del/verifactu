<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class WorkerAuditProcessor implements RedsysJobProcessor
{
    public bool $called = false;
    public function __construct(private \Closure $operation) {}
    public function process(\PDO $sifDb, array $job): array
    {
        $this->called = true;
        Assert::same(false, $sifDb->inTransaction());
        return ($this->operation)($sifDb, $job);
    }
}

final class WorkerAuditWriter implements PaymentActionEventWriter
{
    public ?string $failOn = null;
    public ?\Closure $observe = null;
    public function append(\PDO $db, array $event): string
    {
        if ($this->observe !== null) { ($this->observe)($db, $event); }
        if ($event['result'] === $this->failOn) { throw new \RuntimeException('audit storage unavailable'); }
        return (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $event);
    }
}

final class PaymentWorkerAuditTest
{
    private const ORDER = '910000000086';

    public function testRequestedOutageBlocksProcessorAndLeavesClaimRecoverable(): void
    {
        $db = TestDatabase::fresh(); $this->queue($db);
        $writer = new WorkerAuditWriter(); $writer->failOn = 'REQUESTED';
        $processor = new WorkerAuditProcessor(static fn () => []);
        Assert::throws(\RuntimeException::class, fn () => $this->worker($processor, $writer)->runOne($db, 'uc086-worker', $this->now()));
        Assert::same(false, $processor->called);
        Assert::same('PROCESSING', $this->state($db));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testTerminalAndQueueCommitTogetherAndRecoveryReusesCommittedMoney(): void
    {
        $db = TestDatabase::fresh(); $this->queue($db);
        $processor = $this->paymentProcessor($db);
        $writer = new WorkerAuditWriter(); $writer->failOn = 'SUCCEEDED';
        Assert::throws(\RuntimeException::class, fn () => $this->worker($processor, $writer)->runOneForDsOrder(
            $db, self::ORDER, 'uc086-worker', $this->now()));
        Assert::same('PROCESSING', $this->state($db));
        // Economic work committed before the queue phase; no invented rollback.
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
        $writer->failOn = null;
        $observer = TestDatabase::connect();
        $writer->observe = static function (\PDO $tx, array $event) use ($observer): void {
            if ($event['result'] === 'REUSED') {
                Assert::same(true, $tx->inTransaction());
                Assert::same('PROCESSED', $tx->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
                Assert::same('PROCESSING', $observer->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
                Assert::same(3, (int) $observer->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
            }
        };
        $result = $this->worker($processor, $writer)->runOneForDsOrder(
            $db, self::ORDER, 'uc086-worker', $this->now()->modify('+1 hour'));
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(false, array_key_exists('payment_audit_result', $result));
        Assert::same('PROCESSED', $this->state($db));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED', 'REQUESTED', 'REUSED'], $this->results($db));
        $this->assertPairs($db);
    }

    public function testTechnicalErrorQueuesRetryWithoutCopyingSensitiveMessage(): void
    {
        $db = TestDatabase::fresh(); $this->queue($db);
        $processor = new WorkerAuditProcessor(static function (): array { throw new \RuntimeException('secret PAN=4111111111111111'); });
        $result = $this->worker($processor, new WorkerAuditWriter())->runOne($db, 'uc086-worker', $this->now());
        Assert::same('RETRY', $result['status']); Assert::same('RETRY', $this->state($db));
        Assert::same(['REQUESTED', 'QUEUED'], $this->results($db));
        Assert::same(false, str_contains(json_encode($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll()), '4111111111111111'));
        $this->assertPairs($db);
    }

    public function testIncidentJournalQueueAndTerminalAreAtomic(): void
    {
        $db = TestDatabase::fresh(); $this->queue($db);
        $processor = new WorkerAuditProcessor(static function (): array { throw SifException::conflict('synthetic conflict'); });
        $writer = new WorkerAuditWriter(); $writer->failOn = 'REJECTED';
        Assert::throws(\RuntimeException::class, fn () => $this->worker($processor, $writer)->runOne($db, 'uc086-worker', $this->now()));
        Assert::same('PROCESSING', $this->state($db));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
        $writer->failOn = null;
        $result = $this->worker($processor, $writer)->runOne($db, 'uc086-worker', $this->now()->modify('+1 hour'));
        Assert::same('INCIDENT', $result['status']);
        Assert::same('INCIDENT', $this->state($db));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED', 'REQUESTED', 'REJECTED'], $this->results($db));
    }

    public function testRetryAuditOutageCannotPublishRetry(): void
    {
        $db = TestDatabase::fresh(); $this->queue($db);
        $writer = new WorkerAuditWriter(); $writer->failOn = 'QUEUED';
        $processor = new WorkerAuditProcessor(static function (): array { throw new \RuntimeException('synthetic transient failure'); });
        Assert::throws(\RuntimeException::class, fn () => $this->worker($processor, $writer)->runOne($db, 'uc086-worker', $this->now()));
        Assert::same('PROCESSING', $this->state($db));
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
    }

    public function testStaleWorkerNeverOverwritesNewClaim(): void
    {
        $db = TestDatabase::fresh(); $this->queue($db);
        $processor = $this->paymentProcessor($db);
        $stale = new WorkerAuditProcessor(static function (\PDO $db, array $job) use ($processor): array {
            $result = $processor->process($db, $job);
            // Synthetic lease loss: the production fencer must reject it.
            $db->exec("UPDATE redsys_callback_queue SET LOCKED_BY = 'new-worker', ATTEMPTS = ATTEMPTS + 1");
            return $result;
        });
        Assert::throws(\Prisma\Sif\Exception\StaleRedsysJobClaimException::class,
            fn () => $this->worker($stale, new WorkerAuditWriter())->runOne($db, 'old-worker', $this->now()));
        Assert::same('new-worker', $db->query('SELECT LOCKED_BY FROM redsys_callback_queue')->fetchColumn());
        Assert::same('PROCESSING', $this->state($db));
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
    }

    public function testEmptyQueueEmitsNoPaymentAttempt(): void
    {
        $db = TestDatabase::fresh();
        $processor = new WorkerAuditProcessor(static fn () => []);
        Assert::same(null, $this->worker($processor, new WorkerAuditWriter())->runOne($db, 'uc086-worker', $this->now()));
        Assert::same(false, $processor->called);
        Assert::same([], $this->results($db));
    }

    private function worker(RedsysJobProcessor $processor, PaymentActionEventWriter $writer): RedsysCallbackWorker
    {
        return new RedsysCallbackWorker(new RedsysCallbackQueueRepository(new UuidGenerator()), $processor,
            new IncidentRepository(), 5, null, $writer, 'test');
    }
    private function now(): \DateTimeImmutable { return new \DateTimeImmutable('2030-06-19 10:00:00'); }
    private function state(\PDO $db): string { return $db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn(); }
    private function results(\PDO $db): array { return $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN); }
    private function assertPairs(\PDO $db): void
    {
        $rows = $db->query('SELECT UUID_EVENT, CHANGESET_JSON FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        for ($i = 0; $i < count($rows); $i += 2) {
            Assert::same($rows[$i]['UUID_EVENT'], json_decode($rows[$i+1]['CHANGESET_JSON'], true)['_uc086']['request_event_uuid']);
        }
    }
    private function paymentProcessor(\PDO $db): WorkerAuditProcessor
    {
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));
        $service = new ManualPaymentService(new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),
            new \Prisma\Sif\Service\ManualPaymentPayloadBuilder(), RegisterPaymentTest::paymentServiceFor($db));
        return new WorkerAuditProcessor(static fn (\PDO $db): array => $service->registerByUuid(
            $db, $invoice['uuid_factura'], ['amount' => '80.00', 'movement_date' => '2026-10-26', 'reference' => 'UC086-WORKER', 'bank' => 'SYNTHETIC']));
    }
    private function queue(\PDO $db): void
    {
        $intent = (new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator()))->create($db, [
            'ds_order' => self::ORDER, 'idpag' => 700, 'source_type' => 'CURS', 'source_id' => '700',
            'expected_amount' => '80.00', 'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => ['inscription' => ['ID' => 700, 'IDPAG' => 700, 'ANY' => 2026, 'MES' => '10',
                'CURS' => 'ABC', 'NOM' => 'Maria', 'COGNOMS' => 'Exemple', 'DNI' => '12345678Z', 'A_PAGAR' => '80.00'],
                'course' => ['NOM_CURS' => 'Curs de prova'], 'payment' => ['amount' => '80.00']],
        ]);
        $notification = (new RedsysNotificationRepository())->recordReceived($db, self::ORDER, 700, '80.00', '0000', true, ['source' => 'test'], 'VALIDATED');
        (new RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue($db, (int) $notification['notification_id'], $intent['uuid_intent']);
    }
}
