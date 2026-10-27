<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\AeatDeliveryUncertainException;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalLifecycleCoverageTest
{
    public function testBatteryNormalAccepted(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|NORMAL',
        ]));

        $result = $this->processor($db, $this->terminalTransport('ACCEPTED'))->processNext();

        Assert::same(true, $result['processed']);
        Assert::same('ACCEPTED', $result['aeat_status']);
        Assert::same('SENT', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('ACCEPTED', (string) $db->query('SELECT ESTAT_AEAT FROM factura')->fetchColumn());
    }

    public function testBatteryRectification(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|RECTIFICATION|ORIGINAL',
        ]));
        // Confirm the original first, then use the audited UC005 command.
        // Creating an R through the legacy issuer alone is intentionally held by the send guard.
        $accepted = $this->processor($db, $this->terminalTransport('ACCEPTED'))->processNext();
        Assert::same('ACCEPTED', $accepted['aeat_status']);
        $commands = $this->rectificationCommands($db);
        $actor = ['actor_id'=>'battery-operator','roles'=>['FACTURACIO'],
            'request_id'=>'battery-rectification-preview','source_channel'=>'INTERNAL_API',
            'rectification_role'=>'FACTURACIO','rectification_scope'=>['preview'=>true,'issue'=>true]];
        $input = ['amount'=>'-40.00','reason'=>'DEVOLUCIO_PARCIAL','mode'=>'DIFERENCIES'];
        $classification = ['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'AMOUNT_DECREASE',
            'policy_version'=>'2026-10','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES'];
        $preview = $commands->preview($actor,$original['uuid_factura'],$input,$classification);
        $actor['request_id'] = 'battery-rectification-confirm';
        $rectification = $commands->confirm($actor,$original['uuid_factura'],$input,$classification,$preview['fingerprint']);
        $batch = $this->processor($db, $this->terminalTransport('ACCEPTED'))->processBatch(10);
        Assert::same(2, 1 + $batch['processed']);
        Assert::same('R2026/000001', $rectification['num_visible']);
        Assert::same(
            'R1',
            (string) $db->query(
                "SELECT TIPUS_FACTURA FROM factura WHERE UUID_FACTURA = "
                . $db->quote($rectification['uuid_factura'])
            )->fetchColumn()
        );
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM fiscal_queue WHERE STATUS = 'SENT'")->fetchColumn());
        Assert::same('RECTIFIED', (string) $db->query(
            "SELECT ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = " . $db->quote($original['uuid_factura'])
        )->fetchColumn());
    }

    public function testBatteryCancellation(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|CANCELLATION',
        ]));
        $this->fiscalRecordService($db)->createCancellationByUuid(
            $invoice['uuid_factura'],
            ['reason' => 'FACTURA_EMESA_PER_ERROR']
        );

        $batch = $this->processor($db, $this->terminalTransport('ACCEPTED'))->processBatch(10);

        Assert::same(2, $batch['processed']);
        Assert::same('CANCELLED', (string) $db->query('SELECT ESTAT_FACTURA FROM factura')->fetchColumn());
        Assert::same(
            'ANULACIO',
            (string) $db->query('SELECT TIPUS_REGISTRE FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1')
                ->fetchColumn()
        );
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM fiscal_queue WHERE STATUS = 'SENT'")->fetchColumn());
    }

    public function testBatteryRejected(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|REJECTED',
        ]));

        $result = $this->processor($db, $this->terminalTransport('REJECTED', [
            'error_code' => 'TEST_REJECT',
            'error_message' => 'Synthetic rejection',
        ]))->processNext();

        Assert::same('REJECTED', $result['aeat_status']);
        Assert::same(true, $result['requires_review']);
        // UC077's integrated terminal-rejection contract preserves REJECTED
        // and stops the queue in DEAD_LETTER, with a review incident.
        Assert::same('DEAD_LETTER', $result['queue_status']);
        Assert::same('DEAD_LETTER', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('REJECTED', (string) $db->query('SELECT ESTAT_AEAT FROM factura')->fetchColumn());
        $incident=$db->query("SELECT ID, ESTAT FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_REJECTED'")
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same('OPEN',$incident['ESTAT']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM sif_incident_action WHERE INCIDENT_ID = '
            . (int)$incident['ID'] . " AND ACTION_TYPE = 'OPEN'")->fetchColumn());
    }

    public function testBatteryAcceptedWithErrors(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|ACCEPTED-WITH-ERRORS',
        ]));

        $result = $this->processor($db, $this->terminalTransport('ACCEPTED_WITH_ERRORS', [
            'error_code' => 'TEST_WARNING',
            'error_message' => 'Synthetic accepted warning',
        ]))->processNext();

        Assert::same('ACCEPTED_WITH_ERRORS', $result['aeat_status']);
        Assert::same(true, $result['requires_review']);
        Assert::same('SENT', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(
            'ACCEPTED_WITH_ERRORS',
            (string) $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn()
        );
    }

    public function testBatteryTimeoutHoldsAndBlocksLaterChainRecords(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|TIMEOUT|FIRST',
        ]));
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|TIMEOUT|SECOND',
        ]));

        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                throw new AeatDeliveryUncertainException('Synthetic timeout after submission attempt');
            }
        };
        $processor = $this->processor($db, $transport);

        $timeout = $processor->processNext();
        $blocked = $processor->processNext();

        Assert::same('REVIEW', $timeout['queue_status']);
        Assert::same(true, $timeout['requires_review']);
        Assert::same(false, $blocked['processed']);
        $statuses = $db->query('SELECT STATUS FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same(['REVIEW', 'PENDING'], $statuses);
    }

    public function testBatteryDuplicateIsTerminalButRequiresReview(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|DUPLICATE',
        ]));

        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                return [
                    'status' => 'ACCEPTED',
                    'request_xml' => '<duplicate-test/>',
                    'response' => [
                        'csv' => 'DUPLICATE-CSV',
                        'duplicate' => true,
                        'requires_review' => true,
                    ],
                ];
            }
        };
        $processor = $this->processor($db, $transport);
        $result = $processor->processNext();

        Assert::same('ACCEPTED', $result['aeat_status']);
        Assert::same(true, $result['requires_review']);
        Assert::same('SENT', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(false, $processor->processNext()['processed']);
    }

    public function testBatteryRecoveryReconcilesBeforeContinuingChain(): void
    {
        $db = TestDatabase::fresh();
        // The fixed 04/10 Madrid DATETIME fixture is UTC+02:00.
        $db->exec("SET time_zone = '+02:00'");
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|RECOVERY|FIRST',
        ]));
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATTERY|RECOVERY|SECOND',
        ]));
        $db->exec(
            "UPDATE fiscal_queue
             SET STATUS = 'PROCESSING', ATTEMPTS = 1, LOCKED_AT = '2026-10-04 10:00:00',
                 CLAIM_TOKEN = '11111111-2222-4333-8444-555555555555'
             WHERE ID = (SELECT first_id FROM (
                 SELECT MIN(ID) AS first_id FROM fiscal_queue
             ) x)"
        );

        $processor = $this->processor($db, $this->terminalTransport('ACCEPTED'));
        $recovered = $processor->recoverStaleLocks(
            3600,
            new \DateTimeImmutable('2026-10-04 12:00:01', new \DateTimeZone('Europe/Madrid'))
        );
        $blocked = $processor->processNext();

        Assert::same(1, $recovered);
        Assert::same(false, $blocked['processed']);
        Assert::same(
            ['REVIEW', 'PENDING'],
            $db->query('SELECT STATUS FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );

        $queueId = (int) $db->query('SELECT MIN(ID) FROM fiscal_queue')->fetchColumn();
        $repo = new FiscalQueueRepository();
        (new TransactionRunner($db))->run(function (\PDO $tx) use ($repo, $queueId): void {
            $item = $repo->reviewForUpdate($tx, $queueId);
            $repo->reconcileReview(
                $tx,
                $item,
                'ACCEPTED',
                ['csv' => 'RECOVERED-CSV'],
                '<reconciled-request/>'
            );
        });

        $next = $processor->processNext();

        Assert::same(true, $next['processed']);
        Assert::same('ACCEPTED', $next['aeat_status']);
        Assert::same(
            ['SENT', 'SENT'],
            $db->query('SELECT STATUS FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    private function terminalTransport(string $status, array $response = []): AeatTransport
    {
        return new class($status, $response) implements AeatTransport {
            public function __construct(private string $status, private array $response)
            {
            }

            public function send(array $fiscalPayload): array
            {
                return [
                    'status' => $this->status,
                    'request_xml' => '<battery fiscal-order="' . $fiscalPayload['fiscal_order'] . '"/>',
                    'response' => $this->response,
                ];
            }
        };
    }

    private function processor(\PDO $db, AeatTransport $transport): FiscalQueueProcessor
    {
        return new FiscalQueueProcessor(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            $transport,
            3
        );
    }

    private function fiscalRecordService(\PDO $db): FiscalRecordService
    {
        return new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder(),
            null,
            null,
            FiscalRecordLegacyTestAuthorization::forIsolatedTest(
                'test',
                (string) ((require dirname(__DIR__, 2) . '/config/sif.php')['db']['dsn'] ?? '')
            )
        );
    }

    private function rectificationCommands(\PDO $db): \Prisma\Sif\Service\RectificationCommandService
    {
        $invoices = new ManualPaymentInvoiceRepository();
        $builder = new ManualRectificationPayloadBuilder();
        return new \Prisma\Sif\Service\RectificationCommandService(
            $db,$invoices,$builder,
            new ManualRectificationService($invoices,new RectificationRepository(),$builder,IssueInvoiceTest::serviceFor($db)),
            new \Prisma\Sif\Service\FiscalCorrectionDecisionGuard(),
            new \Prisma\Sif\Service\PayloadIdempotencyValidator(),
            new \Prisma\Sif\Repository\SifAuditEventRepository(new \Prisma\Sif\Domain\UuidGenerator()),
            new \Prisma\Sif\Repository\OperationalEventRepository(new \Prisma\Sif\Domain\UuidGenerator()),
            'test'
        );
    }
}
