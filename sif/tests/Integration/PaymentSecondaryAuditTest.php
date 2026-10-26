<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentEvidenceExportAudit;
use Prisma\Sif\Service\PaymentProcessPhaseAudit;
use Prisma\Sif\Service\RedsysSignedCallbackReviewService;
use Prisma\Sif\Service\UsocCaseReconciler;
use Prisma\Sif\Service\UsocEntityPaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class SecondaryAuditWriter implements PaymentActionEventWriter
{
    public function __construct(public ?string $failOn = null, public ?string $action = null) {}
    public function append(\PDO $db, array $event): string
    {
        if ($event['result'] === $this->failOn && ($this->action === null || $event['action'] === $this->action)) {
            throw new \RuntimeException('audit storage unavailable');
        }
        return (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $event);
    }
}

final class PaymentSecondaryAuditTest
{
    public function testAuditOutagesNeverUndoTheSignedQuarantineBarrier(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $parameters = base64_encode('{"synthetic":"uc086-sensitive-envelope"}');
        $hash = hash('sha256', $parameters);
        $journal->archiveVerified($db, ['ds_order' => '910000000087', 'amount' => '10.00',
            'response_code' => '0000', 'currency' => 'EUR', 'terminal' => '1',
            'merchant_code' => 'synthetic', 'signature_version' => 'HMAC_SHA256_V1', 'payload_hash' => $hash,
            'redsys' => ['merchant_parameters' => $parameters, 'received_signature' => 'synthetic-bank-signature']]);
        foreach (['REQUESTED', 'PARTIAL'] as $failure) {
            $service = new RedsysSignedCallbackReviewService($journal, new IncidentRepository(), new SecondaryAuditWriter($failure), 'test');
            Assert::throws(\RuntimeException::class, fn () => $service->quarantine($db, '910000000087', $hash, 'LEGACY_SIGNING_KEY'));
            Assert::same('REVIEW_REQUIRED', $db->query('SELECT STATUS FROM redsys_signed_callback_evidence')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        }
        $service = new RedsysSignedCallbackReviewService($journal, new IncidentRepository(), new SecondaryAuditWriter(), 'test');
        $service->quarantine($db, '910000000087', $hash, 'LEGACY_SIGNING_KEY');
        $service->quarantine($db, '910000000087', $hash, 'SIGNED_EVIDENCE_REVIEW_REQUIRED');
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED', 'REQUESTED', 'PARTIAL', 'REQUESTED', 'REUSED'], $this->results($db));
        $audit = json_encode($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll());
        Assert::same(false, str_contains($audit, $parameters));
        Assert::same(false, str_contains($audit, 'synthetic-bank-signature'));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
    }

    public function testUsocPaymentAndReconciliationHaveSeparateDurableAuditPairs(): void
    {
        $db = TestDatabase::fresh();
        [$service, $uuidInvoice] = $this->usoc($db, new SecondaryAuditWriter());
        $first = $service->registerByEntityInvoiceUuid($db, $uuidInvoice, $this->input(), $this->context());
        $second = $service->registerByEntityInvoiceUuid($db, $uuidInvoice, $this->input(), $this->context());
        Assert::same(false, $first['reconciliation_pending']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REUSED', 'REQUESTED', 'SUCCEEDED'], $this->results($db));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testUsocTerminalOutageRollsBackChargeAndAllocation(): void
    {
        $db = TestDatabase::fresh();
        [$service, $uuidInvoice] = $this->usoc($db, new SecondaryAuditWriter('SUCCEEDED', 'CREATE'));
        Assert::throws(\RuntimeException::class, fn () => $service->registerByEntityInvoiceUuid($db, $uuidInvoice, $this->input(), $this->context()));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
    }

    public function testUsocReconciliationOutageKeepsMoneyAndRollsBackProjection(): void
    {
        $db = TestDatabase::fresh();
        $writer = new SecondaryAuditWriter('SUCCEEDED', 'RECONCILE');
        [$service, $uuidInvoice] = $this->usoc($db, $writer);
        $before = $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn();
        $first = $service->registerByEntityInvoiceUuid($db, $uuidInvoice, $this->input(), $this->context());
        Assert::same(true, $first['reconciliation_pending']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same($before, $db->query('SELECT STATUS FROM usoc_financing_case')->fetchColumn());
        Assert::same(['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'FAILED'], $this->results($db));
        $writer->failOn = null;
        $second = $service->registerByEntityInvoiceUuid($db, $uuidInvoice, $this->input(), $this->context());
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(false, $second['reconciliation_pending']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testExportCannotReleaseReportWhenAuditFails(): void
    {
        $db = TestDatabase::fresh();
        foreach (['REQUESTED', 'SUCCEEDED'] as $failure) {
            $readCalled = false;
            $service = new PaymentEvidenceExportAudit(new SecondaryAuditWriter($failure));
            Assert::throws(\RuntimeException::class, function () use ($service, $db, &$readCalled): void {
                $service->run($db, ['env' => 'test'], function () use (&$readCalled): array {
                    $readCalled = true;
                    // The fault writer refuses the terminal before its FK write.
                    return ['payment' => ['uuid_payment' => '11111111-1111-4111-8111-111111111111']];
                });
            });
            Assert::same($failure !== 'REQUESTED', $readCalled);
        }
    }

    public function testExistingEvidenceClisAuditExportsWithoutChangingEconomicCorrelation(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));
        $manual = $this->manual($db);
        $payment = (new PaymentActionGateway($db, new TransactionRunner($db), new SecondaryAuditWriter()))->run(
            $this->context(), fn (\PDO $db) => $manual->registerByUuidInTransaction($db, $invoice['uuid_factura'], $this->input()));
        foreach (['verify-uc002-payment-evidence.php', 'verify-manual-installment-evidence.php'] as $script) {
            for ($i = 0; $i < 2; $i++) {
                $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/scripts/' . $script,
                    '--uuid-payment=' . $payment['uuid_payment']], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($process)) { throw new \RuntimeException('Could not launch evidence CLI'); }
                fclose($pipes[0]);
                $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                $exit = proc_close($process);
                Assert::same('', $error);
                $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
                Assert::same($payment['uuid_payment'], $report['payment']['uuid_payment']);
                Assert::same('uc086-secondary', $report['correlation_id']);
                // The diagnostic can legitimately report incomplete evidence;
                // successful export must never upgrade its economic checks.
                Assert::same($script === 'verify-uc002-payment-evidence.php' && !$report['ok'] ? 1 : 0, $exit);
            }
        }
        Assert::same(8, (int) $db->query("SELECT COUNT(*) FROM payment_action_event WHERE ACTION = 'EXPORT'")->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testDetachedProcessTerminalOutageKeepsMoneyAndReplayReusesIt(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));
        $manual = $this->manual($db);
        $process = fn (\PDO $db): array => $manual->registerByUuid($db, $invoice['uuid_factura'], $this->input());
        $writer = new SecondaryAuditWriter('SUCCEEDED');
        $audit = new PaymentProcessPhaseAudit($writer);
        Assert::throws(\RuntimeException::class, fn () => $audit->run($db, ['env' => 'test'], 'uc086-process', 'synthetic-cli', $process));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
        $writer->failOn = null;
        $result = $audit->run($db, ['env' => 'test'], 'uc086-process', 'synthetic-cli', $process);
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(['REQUESTED', 'FAILED', 'REQUESTED', 'REUSED'], $this->results($db));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        $metadata = json_decode($db->query('SELECT CHANGESET_JSON FROM payment_action_event ORDER BY ID DESC LIMIT 1')->fetchColumn(), true);
        Assert::same('INDEPENDENT_COMMITS', $metadata['execution_boundary']);
    }

    public function testDetachedProcessRequestedOutagePreventsExecution(): void
    {
        $db = TestDatabase::fresh(); $called = false;
        $audit = new PaymentProcessPhaseAudit(new SecondaryAuditWriter('REQUESTED'));
        Assert::throws(\RuntimeException::class, function () use ($audit, $db, &$called): void {
            $audit->run($db, ['env' => 'test'], 'uc086-process', 'synthetic-cli', function () use (&$called): array {
                $called = true; return [];
            });
        });
        Assert::same(false, $called);
        Assert::same([], $this->results($db));
    }

    public function testDetachedProcessExceptionAfterCommitPreservesOriginalAndMoney(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['emesa_abans_cobrament' => 1]));
        $manual = $this->manual($db); $error = new \RuntimeException('private projection data');
        $actual = Assert::throws(\RuntimeException::class, fn () => (new PaymentProcessPhaseAudit())->run(
            $db, ['env' => 'test'], 'uc086-process', 'synthetic-cli', function (\PDO $db) use ($manual, $invoice, $error): array {
                $manual->registerByUuid($db, $invoice['uuid_factura'], $this->input());
                throw $error;
            }));
        Assert::same($error, $actual);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $this->results($db));
        Assert::same(false, str_contains(json_encode($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll()), 'private projection data'));
    }

    public function testIndependentImportPhaseDoesNotCopySignedEnvelopeToAudit(): void
    {
        $db = TestDatabase::fresh();
        $report = (new PaymentProcessPhaseAudit())->run($db, ['env' => 'test'], 'uc086-import', 'trusted-collector',
            static fn (): array => ['ok' => true, 'evidence_id' => 'synthetic-id', 'signed_receipt' => 'private-envelope'],
            'IMPORT', 'INDEPENDENT_RECEIPT_INTAKE');
        Assert::same('synthetic-id', $report['evidence_id']);
        Assert::same(['REQUESTED', 'SUCCEEDED'], $this->results($db));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(false, str_contains(json_encode($db->query('SELECT CHANGESET_JSON FROM payment_action_event')->fetchAll()), 'private-envelope'));
    }

    private function manual(\PDO $db): ManualPaymentService
    {
        return new ManualPaymentService(new ManualPaymentInvoiceRepository(), new ManualPaymentPayloadBuilder(), RegisterPaymentTest::paymentServiceFor($db));
    }
    private function usoc(\PDO $db, PaymentActionEventWriter $writer): array
    {
        $invoices = IssueInvoiceTest::serviceFor($db);
        $student = $invoices->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC086-USOC-STUDENT', 'emesa_abans_cobrament' => 1]));
        $entity = $invoices->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC086-USOC-ENTITY', 'emesa_abans_cobrament' => 1]));
        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice($db, 880, 980, $student['uuid_factura'], '120.00', '120.00', 'UC086ORDER');
        $cases->recordEntityInvoice($db, 880, 980, $student['uuid_factura'], $entity['uuid_factura'], '120.00', '120.00', 'UC086ORDER');
        return [new UsocEntityPaymentService($cases, $this->manual($db), new UsocCaseReconciler($cases), $writer), $entity['uuid_factura']];
    }
    private function input(): array { return ['amount' => '30.00', 'movement_date' => '2026-10-26', 'reference' => 'UC086-SECONDARY', 'bank' => 'SYNTHETIC']; }
    private function context(): array
    {
        return ['request_id' => 'uc086-secondary', 'correlation_id' => 'uc086-secondary', 'action' => 'CREATE',
            'source_environment' => 'TEST', 'source_channel' => 'CLI', 'actor_type' => 'PROCESS', 'actor_id' => 'uc086-secondary', 'actor_role' => 'SYSTEM'];
    }
    private function results(\PDO $db): array { return $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN); }
}
