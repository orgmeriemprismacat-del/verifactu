<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\VerifactuQrUrlBuilder;
use Prisma\Sif\Contract\{PdfRendererInterface, QrDecoderVerifierInterface, QrRendererInterface};
use Prisma\Sif\Repository\{DocumentJobRepository, DocumentRepository, InvoiceReadRepository};
use Prisma\Sif\Service\{FiscalDocumentWorker, FiscalInvoiceHtmlBuilder, PrivateDocumentStore};
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

final class FiscalDocumentWorkerTest
{
    public function testGeneratesVerifiesStoresAndRegistersQrAndPdf(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|DOCUMENTS|UC078',
            'source_channel' => 'INTRANET',
        ]));

        foreach (['QR', 'PDF'] as $type) {
            $db->prepare(
                "INSERT INTO document_job (
                    UUID_JOB, UUID_FACTURA, DOCUMENT_TYPE, IDEMPOTENCY_KEY,
                    GENERATOR_VERSION, STATUS, CORRELATION_ID
                 ) VALUES (?, ?, ?, ?, 'fiscal-document-v1', 'PENDING', 'UC078-TEST')"
            )->execute([
                $this->uuidV4(),
                $invoice['uuid_factura'],
                $type,
                'DOC|TEST|' . $invoice['uuid_factura'] . '|' . $type,
            ]);
        }

        $root = sys_get_temp_dir() . '/sif-doc-worker-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);

        $qrRenderer = new class implements QrRendererInterface {
            public function renderPng(string $payload): string
            {
                return "\x89PNG\r\n\x1a\n" . hash('sha256', $payload, true);
            }
        };
        $qrVerifier = new class implements QrDecoderVerifierInterface {
            public int $calls = 0;
            public function assertDecodesTo(string $pngBytes, string $expectedPayload): void
            {
                $this->calls++;
                Assert::same(true, str_starts_with($pngBytes, "\x89PNG\r\n\x1a\n"));
                Assert::stringContainsString('prewww2.aeat.es', $expectedPayload);
                Assert::stringContainsString('nif=G17881988', $expectedPayload);
                Assert::stringContainsString('importe=120.00', $expectedPayload);
            }
        };
        $pdfRenderer = new class implements PdfRendererInterface {
            public int $calls = 0;
            public function render(string $html): string
            {
                $this->calls++;
                Assert::stringContainsString('QR tributario:', $html);
                Assert::stringContainsString('VERI*FACTU', $html);
                Assert::stringContainsString('width:35mm;height:35mm', $html);
                return "%PDF-1.4\n" . hash('sha256', $html);
            }
        };

        try {
            $worker = new FiscalDocumentWorker(
                $db,
                new DocumentJobRepository(),
                new InvoiceReadRepository(),
                new DocumentRepository(),
                new PrivateDocumentStore($root),
                $qrRenderer,
                $qrVerifier,
                new FiscalInvoiceHtmlBuilder('Associacio PrisMa', 'G17881988'),
                $pdfRenderer,
                new VerifactuQrUrlBuilder(),
                1,
                2,
                'preproduction',
                'G17881988'
            );

            $qr = $worker->runOnce();
            $pdf = $worker->runOnce();
            $empty = $worker->runOnce();

            Assert::same(true, $qr['ok']);
            Assert::same('QR', $qr['document_type']);
            Assert::same(true, $pdf['ok']);
            Assert::same('PDF', $pdf['document_type']);
            Assert::same(false, $empty['processed']);
            Assert::same('EMPTY', $empty['reason']);
            Assert::same(2, $qrVerifier->calls);
            Assert::same(1, $pdfRenderer->calls);

            Assert::same(
                2,
                (int) $db->query("SELECT COUNT(*) FROM document_job WHERE STATUS = 'DONE'")->fetchColumn()
            );
            Assert::same(
                2,
                (int) $db->query("SELECT COUNT(*) FROM factura_documents WHERE ESTAT = 'READY'")->fetchColumn()
            );

            $rows = $db->query(
                'SELECT TIPUS, PATH_FITXER, HASH_FITXER FROM factura_documents ORDER BY ID'
            )->fetchAll(\PDO::FETCH_ASSOC);
            Assert::same('QR', $rows[0]['TIPUS']);
            Assert::same('PDF', $rows[1]['TIPUS']);
            foreach ($rows as $row) {
                $bytes = (new PrivateDocumentStore($root))->readVerified(
                    (string) $row['PATH_FITXER'],
                    (string) $row['HASH_FITXER']
                );
                Assert::same(true, $bytes !== '');
            }
        } finally {
            $this->removeTree($root);
        }
    }

    public function testDeadLettersAndOpensIncidentAfterRetryBudget(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|DOCUMENTS|FAIL',
            'source_channel' => 'INTRANET',
        ]));

        $db->prepare(
            "INSERT INTO document_job (
                UUID_JOB, UUID_FACTURA, DOCUMENT_TYPE, IDEMPOTENCY_KEY,
                GENERATOR_VERSION, STATUS, ATTEMPTS, MAX_ATTEMPTS, CORRELATION_ID
             ) VALUES (?, ?, 'QR', ?, 'fiscal-document-v1', 'PENDING', 0, 1, 'UC078-FAIL')"
        )->execute([
            $this->uuidV4(),
            $invoice['uuid_factura'],
            'DOC|FAIL|' . $invoice['uuid_factura'],
        ]);

        $root = sys_get_temp_dir() . '/sif-doc-worker-fail-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);

        try {
            $worker = new FiscalDocumentWorker(
                $db,
                new DocumentJobRepository(),
                new InvoiceReadRepository(),
                new DocumentRepository(),
                new PrivateDocumentStore($root),
                new class implements QrRendererInterface {
                    public function renderPng(string $payload): string
                    {
                        throw new \RuntimeException('Synthetic QR renderer failure');
                    }
                },
                new class implements QrDecoderVerifierInterface {
                    public function assertDecodesTo(string $pngBytes, string $expectedPayload): void {}
                },
                new FiscalInvoiceHtmlBuilder('Associacio PrisMa', 'G17881988'),
                new class implements PdfRendererInterface {
                    public function render(string $html): string { return '%PDF-1.4'; }
                },
                new VerifactuQrUrlBuilder(),
                1,
                2,
                'preproduction',
                'G17881988'
            );

            $result = $worker->runOnce();

            Assert::same(false, $result['ok']);
            Assert::same('DEAD_LETTER', $result['status']);
            Assert::same(
                'DEAD_LETTER',
                (string) $db->query('SELECT STATUS FROM document_job LIMIT 1')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    "SELECT COUNT(*) FROM errors_verifactu
                     WHERE TIPUS_INCIDENCIA = 'DOCUMENT_DEAD_LETTER'"
                )->fetchColumn()
            );
        } finally {
            $this->removeTree($root);
        }
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    private function removeTree(string $path): void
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
            $child = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($child)) {
                $this->removeTree($child);
            } else {
                @unlink($child);
            }
        }
        @rmdir($path);
    }
}
