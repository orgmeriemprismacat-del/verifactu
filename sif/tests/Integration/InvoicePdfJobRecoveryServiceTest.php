<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Service\InvoicePdfJobRecoveryService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoicePdfJobRecoveryServiceTest
{
    public function testGeneralIssuanceAtomicallyEnqueuesPdfAndReplayDoesNotDuplicateIt(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|CENTRAL-PDF|IDEMPOTENT',
        ]);

        $first = $service->issueInvoice($payload);
        $second = $service->issueInvoice($payload);

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same('PENDING', $first['document_status']);
        Assert::same('PENDING', $second['document_status']);
        Assert::same('PENDING', $first['status']['pdf']);
        Assert::same('PDF', $first['document_job']['type']);
        Assert::same(false, $first['document_job']['reused']);
        Assert::same(true, $second['document_job']['reused']);
        Assert::same($first['document_job']['uuid_job'], $second['document_job']['uuid_job']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
    }

    public function testRecoveryDryRunIsReadonlyAndApplyRepairsMissingJobWithoutNewInvoice(): void
    {
        $db = TestDatabase::fresh();
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|CENTRAL-PDF|LOST-JOB',
        ]);
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        $originalJob = $issued['document_job']['uuid_job'];

        // Simulate an old invoice with a missing PDF job; never do this on
        // a real fiscal database.
        $delete = $db->prepare('DELETE FROM document_job WHERE UUID_FACTURA = ?');
        $delete->execute([$issued['uuid_factura']]);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());

        $recovery = new InvoicePdfJobRecoveryService(
            $db,
            new TransactionRunner($db),
            new DocumentJobRepository(),
            new InvoiceDocumentSnapshotRepository(),
            'uc004-fiscal-pdf-v1'
        );

        $preview = $recovery->run(100, false);
        Assert::same('DRY_RUN', $preview['mode']);
        Assert::same(1, $preview['candidates']);
        Assert::same(0, $preview['enqueued']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());

        $applied = $recovery->run(100, true);
        Assert::same(true, $applied['ok']);
        Assert::same(1, $applied['enqueued']);
        Assert::same(0, $applied['failed']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
        Assert::notSame($originalJob, (string) $db->query('SELECT UUID_JOB FROM document_job')->fetchColumn());

        // A normal replay reuses the recovered job and original fiscal graph.
        $reused = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same(true, $reused['document_job']['reused']);

        Assert::same(0, $recovery->run(100, true)['candidates']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
    }

    public function testReadyLegacyPdfWithoutJobIsNotRegeneratedOnReplayOrRecovery(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|CENTRAL-PDF|LEGACY-READY',
        ]);
        $first = $service->issueInvoice($payload);

        $delete = $db->prepare('DELETE FROM document_job WHERE UUID_FACTURA = ?');
        $delete->execute([$first['uuid_factura']]);
        (new \Prisma\Sif\Repository\DocumentRepository())->registerDocument(
            $db,
            $first['uuid_factura'],
            'PDF',
            'factures/test/legacy.pdf',
            '%PDF-1.4 ready artifact',
            'READY'
        );

        $reused = $service->issueInvoice($payload);
        Assert::same(true, $reused['idempotency_reused']);
        Assert::same('READY', $reused['document_status']);
        Assert::same('READY', $reused['status']['pdf']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());

        $recovery = new InvoicePdfJobRecoveryService(
            $db,
            new TransactionRunner($db),
            new DocumentJobRepository(),
            new InvoiceDocumentSnapshotRepository(),
            'uc004-fiscal-pdf-v1'
        );
        Assert::same(0, $recovery->run(100, false)['candidates']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testAFailedInvoiceTransactionDoesNotLeaveOrphanPdfJobs(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);

        Assert::throws(\RuntimeException::class, static function () use ($service): void {
            $service->issueInvoice(
                Fixtures::invoicePayload(['idempotency_key' => 'TEST|CENTRAL-PDF|ROLLBACK']),
                static function (): void {
                    throw new \RuntimeException('Simulated pre-commit error');
                }
            );
        });

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
    }
}
