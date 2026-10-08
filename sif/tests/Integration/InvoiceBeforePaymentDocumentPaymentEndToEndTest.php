<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentProjectionService;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentQueueService;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceBeforePaymentDocumentPaymentEndToEndTest
{
    public function testIssueDocumentDownloadAndLaterPaymentKeepSameFiscalInvoice(): void
    {
        $db = TestDatabase::fresh();
        $root = $this->temporaryDirectory();

        try {
            $invoiceService = new InvoiceBeforePaymentService(
                new InvoiceBeforePaymentPayloadBuilder(),
                IssueInvoiceTest::serviceFor($db),
                new InvoiceBeforePaymentDocumentQueueService(
                    new TransactionRunner($db),
                    new DocumentJobRepository(),
                    'uc004-e2e-pdf-v1'
                )
            );

            $invoice = $invoiceService->issueBeforePayment(
                Fixtures::invoicePayload([
                    'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|E2E:DOCUMENT-PAYMENT',
                    'source_channel' => 'INTRANET',
                    'created_by' => 'uc004-e2e-test',
                    'relations' => [[
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 901,
                        'relation_type' => 'ORIGIN',
                    ]],
                    'lines' => [[
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 901,
                    ]],
                ])
            );

            Assert::same(true, $invoice['ok']);
            Assert::same(false, $invoice['idempotency_reused']);
            Assert::same('PENDING', $invoice['document_status']);
            Assert::same(
                'PENDING',
                (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
            );
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

            $beforeDocuments = (new InvoiceReadRepository())->findDocumentJobs(
                $db,
                (string) $invoice['uuid_factura']
            );
            $beforeProjection = (new InvoiceBeforePaymentDocumentProjectionService())->project(
                [],
                $beforeDocuments
            );
            Assert::same('PENDING', $beforeProjection['document_status']);
            Assert::same(false, $beforeProjection['download_available']);

            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    return [
                        'contents' => '%PDF-1.4 UC004-E2E ' . $job['UUID_FACTURA'],
                        'extension' => 'pdf',
                    ];
                }
            };

            $processed = (new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository()
            ))->processNext();

            Assert::same(true, $processed['ok']);
            Assert::same('COMPLETED', $processed['status']);
            Assert::same($invoice['uuid_factura'], $processed['uuid_factura']);

            $reads = new InvoiceReadRepository();
            $projection = (new InvoiceBeforePaymentDocumentProjectionService())->project(
                $reads->findDocumentMetadata($db, (string) $invoice['uuid_factura']),
                $reads->findDocumentJobs($db, (string) $invoice['uuid_factura'])
            );

            Assert::same('READY', $projection['document_status']);
            Assert::same(true, $projection['download_available']);
            Assert::same(true, (int) $projection['document_id'] > 0);

            $documentId = (int) $projection['document_id'];
            $actor = [
                'actor_id' => 'uc004-e2e-operator',
                'roles' => ['FACTURACIO'],
                'source_channel' => 'INTRANET',
                'request_id' => 'uc004-e2e-document-download',
                'invoice_scope' => [
                    'invoices' => [
                        (string) $invoice['uuid_factura'] => 'FULL',
                    ],
                ],
                'invoice_scope_role' => 'UC004_WRITE',
            ];

            $download = (new InvoiceDocumentAccessService(
                $db,
                new DocumentAccessRepository(),
                $reads,
                new ResolvedDocumentAuthorizationPolicy(),
                new PrivateDocumentStore($root),
                new FiscalDocumentAccessRepository(new UuidGenerator())
            ))->download($actor, $documentId);

            Assert::same(
                '%PDF-1.4 UC004-E2E ' . $invoice['uuid_factura'],
                $download['bytes']
            );
            Assert::same(
                1,
                (int) $db->query(
                    "SELECT COUNT(*) FROM fiscal_document_access WHERE RESULT = 'ALLOWED'"
                )->fetchColumn()
            );

            $payment = RegisterPaymentTest::paymentServiceFor($db)->registerPayment([
                'idempotency_key' => 'TRANSFERENCIA|UC004-E2E|REF:DOCUMENT-PAYMENT',
                'movement_type' => 'CHARGE',
                'method' => 'TRANSFERENCIA',
                'source_channel' => 'INTRANET',
                'amount' => '120.00',
                'movement_date' => '2026-10-08 17:00:00',
                'reference' => 'UC004-E2E-DOCUMENT-PAYMENT',
                'allocations' => [[
                    'uuid_factura' => $invoice['uuid_factura'],
                    'amount' => '120.00',
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ]);

            Assert::same(true, $payment['ok']);
            Assert::same(
                'PAID',
                (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
            );

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
            Assert::same(
                1,
                (int) $db->query(
                    'SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1'
                )->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    'SELECT LAST_NUM FROM fiscal_sequence WHERE TIPUS_SERIE = "A" AND ANY_FACT = 2026'
                )->fetchColumn()
            );
        } finally {
            $this->removeDirectory($root);
        }
    }

    private function temporaryDirectory(): string
    {
        $root = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'uc004-e2e-'
            . bin2hex(random_bytes(8));

        if (!mkdir($root, 0700, true) && !is_dir($root)) {
            throw new \RuntimeException('Could not create UC-004 E2E document directory');
        }

        return $root;
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $candidate = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($candidate) && !is_link($candidate)) {
                $this->removeDirectory($candidate);
            } else {
                @unlink($candidate);
            }
        }

        @rmdir($path);
    }
}
