<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentQueueService;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\TfpdfPdfEngine;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalDocumentJobProcessorTest
{
    public function testProcessesPendingPdfIntoReadyDocumentAndCompletesJob(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|SUCCESS',
            ])
        );

        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:WORKER-SUCCESS'
        );

        $root = $this->temporaryDirectory();

        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    return [
                        'contents' => '%PDF-1.4 rendered-for-' . $job['UUID_FACTURA'],
                        'extension' => 'pdf',
                    ];
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository()
            );

            $result = $processor->processNext();

            Assert::same(true, $result['ok']);
            Assert::same('COMPLETED', $result['status']);
            Assert::same($invoice['uuid_factura'], $result['uuid_factura']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());

            $job = $db->query(
                'SELECT STATUS, ATTEMPTS, FACTURA_DOCUMENT_ID, STORAGE_KEY, OUTPUT_HASH
                 FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);
            $document = $db->query(
                'SELECT ID, UUID_FACTURA, TIPUS, PATH_FITXER, HASH_FITXER, ESTAT
                 FROM factura_documents'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same('COMPLETED', $job['STATUS']);
            Assert::same(1, (int) $job['ATTEMPTS']);
            Assert::same((int) $document['ID'], (int) $job['FACTURA_DOCUMENT_ID']);
            Assert::same('READY', $document['ESTAT']);
            Assert::same('PDF', $document['TIPUS']);
            Assert::same($invoice['uuid_factura'], $document['UUID_FACTURA']);
            Assert::same($document['PATH_FITXER'], $job['STORAGE_KEY']);
            Assert::same($document['HASH_FITXER'], $job['OUTPUT_HASH']);
            Assert::same(true, is_file($root . '/' . $document['PATH_FITXER']));
            Assert::same(null, $processor->processNext());
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRecoversStaleProcessingLeaseAndCompletesSameJob(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|STALE',
            ])
        );

        $queued = (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:WORKER-STALE'
        );

        $db->prepare(
            "UPDATE document_job
             SET STATUS = 'PROCESSING', ATTEMPTS = 1, LOCKED_AT = ?
             WHERE ID = ?"
        )->execute(['2026-01-01 00:00:00.000000', $queued['document_job_id']]);

        $root = $this->temporaryDirectory();

        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    return [
                        'contents' => '%PDF-1.4 recovered-' . $job['UUID_JOB'],
                        'extension' => 'pdf',
                    ];
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                1,
                10,
                60
            );

            $result = $processor->processNext();

            Assert::same(true, $result['ok']);
            Assert::same('COMPLETED', $result['status']);

            $job = $db->query(
                'SELECT STATUS, ATTEMPTS, LAST_ERROR, FACTURA_DOCUMENT_ID
                 FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same('COMPLETED', $job['STATUS']);
            Assert::same(2, (int) $job['ATTEMPTS']);
            Assert::same(null, $job['LAST_ERROR']);
            Assert::same(true, (int) $job['FACTURA_DOCUMENT_ID'] > 0);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testFinalAttemptCrashWithPublishedPdfDoesNotBecomeTerminalError(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|FINAL-PUBLISH',
            ])
        );
        $queued = (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:FINAL-PUBLISH'
        );
        $stmt = $db->prepare('SELECT * FROM document_job WHERE ID = ?');
        $stmt->execute([(int) $queued['document_job_id']]);
        $job = $stmt->fetch(\PDO::FETCH_ASSOC);
        $root = $this->temporaryDirectory();
        $pdf = "%PDF-1.4 immutable-on-final-attempt\n%%EOF";

        try {
            $key = 'factures/' . strtolower((string) $job['UUID_FACTURA']) . '/pdf/'
                . substr(hash('sha256', (string) $job['GENERATOR_VERSION']), 0, 16)
                . '-' . strtolower((string) $job['UUID_JOB']) . '.pdf';
            $writer = new PrivateDocumentWriter($root);
            $writer->writeVerified($key, $pdf);
            $db->prepare(
                "UPDATE document_job
                 SET STATUS = 'PROCESSING',
                     ATTEMPTS = MAX_ATTEMPTS,
                     LOCKED_AT = ?
                 WHERE ID = ?"
            )->execute(['2026-01-01 00:00:00.000000', (int) $job['ID']]);
            $renderer = new class implements FiscalDocumentRendererInterface {
                public bool $called = false;
                public function render(array $snapshot, array $job): array
                {
                    $this->called = true;
                    throw new \RuntimeException('Final attempt recovery must not re-render');
                }
            };
            $processor = new FiscalDocumentJobProcessor(
                $db, new TransactionRunner($db), new DocumentJobRepository(),
                $renderer, $writer, new DocumentRepository(), 1, 10, 60
            );
            $result = $processor->processNext();

            Assert::same(true, $result['ok']);
            Assert::same('COMPLETED', $result['status']);
            Assert::same(true, $result['storage_reused']);
            Assert::same(false, $renderer->called);
            Assert::same(hash('sha256', $pdf), $result['output_hash']);
            $state = $db->query(
                'SELECT STATUS, ATTEMPTS, MAX_ATTEMPTS, OUTPUT_HASH FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('COMPLETED', $state['STATUS']);
            Assert::same((int) $state['MAX_ATTEMPTS'], (int) $state['ATTEMPTS']);
            Assert::same(hash('sha256', $pdf), $state['OUTPUT_HASH']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            Assert::same($pdf, file_get_contents($root . '/' . $key));
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRealPhpProcessExitsAfterTfpdfPublicationBeforeSqlCommit(): void
    {
        $db = TestDatabase::fresh();
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|DOCUMENT-WORKER|REAL-PROCESS-EXIT',
        ]);
        $issuer = IssueInvoiceTest::serviceFor($db);
        $invoice = $issuer->issueInvoice($payload);

        // PR #682: central fiscal issuance itself must enqueue the durable PDF
        // job in the same commit. No UC-004-specific ensurePdf call here.
        Assert::same(true, $invoice['ok']);
        Assert::same(false, $invoice['idempotency_reused']);
        Assert::same('PENDING', $invoice['document_status']);
        Assert::same('PDF', $invoice['document_job']['type']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());

        $queued = [
            'document_job_id' => (int) $invoice['document_job']['id'],
            'uuid_job' => (string) $invoice['document_job']['uuid_job'],
        ];
        $root = $this->temporaryDirectory();

        try {
            // Child connects only to the isolated sif_test* DB. It runs the
            // actual worker + bundled tFPDF and calls exit(92) after the
            // hard-link publication, before registering the document in SQL.
            $command = [
                PHP_BINARY,
                dirname(__DIR__) . '/Support/DocumentCrashAfterPublishWorker.php',
                $root,
            ];
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $pipes = [];
            $process = proc_open($command, $descriptors, $pipes);
            if (!is_resource($process)) {
                throw new \RuntimeException('Could not start crash-recovery worker subprocess');
            }
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            Assert::same(92, $exitCode);

            $stmt = $db->prepare('SELECT * FROM document_job WHERE ID = ?');
            $stmt->execute([(int) $queued['document_job_id']]);
            $job = $stmt->fetch(\PDO::FETCH_ASSOC);
            Assert::same('PROCESSING', $job['STATUS']);
            Assert::same((string) $queued['uuid_job'], (string) $job['UUID_JOB']);
            Assert::same(1, (int) $job['ATTEMPTS']);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            // Filesystem-only publication must not alter the fiscal graph.
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());

            $key = 'factures/' . strtolower((string) $job['UUID_FACTURA']) . '/pdf/'
                . substr(hash('sha256', (string) $job['GENERATOR_VERSION']), 0, 16)
                . '-' . strtolower((string) $job['UUID_JOB']) . '.pdf';
            $original = file_get_contents($root . '/' . $key);
            Assert::same(true, is_string($original));
            Assert::same('%PDF-', substr($original, 0, 5));
            Assert::stringContainsString('/CreationDate', $original);
            Assert::stringContainsString('%%EOF', $original);
            $originalHash = hash('sha256', $original);

            // Make the abandoned lease stale and resume with an engine that
            // fails if asked to render: reuse is the only passing path.
            $db->prepare(
                'UPDATE document_job SET LOCKED_AT = ? WHERE ID = ?'
            )->execute(['2026-01-01 00:00:00.000000', (int) $job['ID']]);
            $renderer = new class implements FiscalDocumentRendererInterface {
                public bool $called = false;
                public function render(array $snapshot, array $job): array
                {
                    $this->called = true;
                    throw new \RuntimeException('Retried after death: tFPDF must not run again');
                }
            };
            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                1,
                10,
                60
            );
            $result = $processor->processNext();
            Assert::same(true, $result['ok']);
            Assert::same(true, $result['storage_reused']);
            Assert::same(false, $renderer->called);
            Assert::same($originalHash, $result['output_hash']);
            Assert::same($original, file_get_contents($root . '/' . $key));
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());

            $stored = $db->query(
                'SELECT STATUS, ATTEMPTS, OUTPUT_HASH FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);
            $document = $db->query(
                'SELECT HASH_FITXER FROM factura_documents'
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('COMPLETED', $stored['STATUS']);
            Assert::same(2, (int) $stored['ATTEMPTS']);
            Assert::same($originalHash, $stored['OUTPUT_HASH']);
            Assert::same($originalHash, $document['HASH_FITXER']);

            // Replay of the original issuance after crash/recovery must return
            // the same fiscal invoice and completed job, not issue a new one.
            $replayed = $issuer->issueInvoice($payload);
            Assert::same(true, $replayed['idempotency_reused']);
            Assert::same($invoice['uuid_factura'], $replayed['uuid_factura']);
            Assert::same($invoice['num_visible'], $replayed['num_visible']);
            Assert::same($invoice['fiscal_order'], $replayed['fiscal_order']);
            Assert::same((string) $queued['uuid_job'], $replayed['document_job']['uuid_job']);
            Assert::same('COMPLETED', $replayed['document_status']);
            Assert::same('COMPLETED', $replayed['status']['pdf']);
            Assert::same(null, $processor->processNext());

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            Assert::same($originalHash, (string) $db->query('SELECT OUTPUT_HASH FROM document_job')->fetchColumn());
            Assert::same($originalHash, (string) $db->query('SELECT HASH_FITXER FROM factura_documents')->fetchColumn());
            Assert::same($original, file_get_contents($root . '/' . $key));
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRecoversRealTfpdfPdfAfterCrashBetweenFilePublicationAndCommit(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|CRASH-AFTER-PUBLISH',
            ])
        );
        $queued = (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:CRASH-AFTER-PUBLISH'
        );
        $stmt = $db->prepare('SELECT * FROM document_job WHERE ID = ?');
        $stmt->execute([(int) $queued['document_job_id']]);
        $job = $stmt->fetch(\PDO::FETCH_ASSOC);
        Assert::same(true, is_array($job));

        $sifRoot = dirname(__DIR__, 2);
        $engine = new TfpdfPdfEngine(
            $sifRoot . '/vendor/tfpdf/tfpdf.php',
            $sifRoot . '/vendor/tfpdf/font/unifont'
        );
        $pdf = $engine->renderHtml(
            '<!doctype html><html><body><h1>Factura recuperada À-2026-0001</h1>'
            . '<p>Original creat amb tFPDF — no tornar a renderitzar.</p></body></html>'
        );
        Assert::same('%PDF-', substr($pdf, 0, 5));
        Assert::stringContainsString('%%EOF', $pdf);
        Assert::stringContainsString('/CreationDate', $pdf);

        $key = 'factures/' . strtolower((string) $job['UUID_FACTURA']) . '/pdf/'
            . substr(hash('sha256', (string) $job['GENERATOR_VERSION']), 0, 16)
            . '-' . strtolower((string) $job['UUID_JOB']) . '.pdf';
        $root = $this->temporaryDirectory();

        try {
            $writer = new PrivateDocumentWriter($root);
            $published = $writer->writeVerified($key, $pdf);
            Assert::same(false, $published['reused']);

            // Simulate death after hard-link publication but before the SQL
            // registerDocument/complete transaction. Only the immutable file
            // exists; the job retains an expired PROCESSING lease.
            $db->prepare(
                "UPDATE document_job
                 SET STATUS = 'PROCESSING', ATTEMPTS = 1, LOCKED_AT = ?
                 WHERE ID = ?"
            )->execute(['2026-01-01 00:00:00.000000', (int) $job['ID']]);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());

            $renderer = new class implements FiscalDocumentRendererInterface {
                public bool $called = false;
                public function render(array $snapshot, array $job): array
                {
                    $this->called = true;
                    throw new \RuntimeException('Recovery must reuse tFPDF bytes, not render again');
                }
            };
            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                $writer,
                new DocumentRepository(),
                1,
                10,
                60
            );
            $result = $processor->processNext();

            Assert::same(true, $result['ok']);
            Assert::same('COMPLETED', $result['status']);
            Assert::same(true, $result['storage_reused']);
            Assert::same(false, $renderer->called);
            Assert::same(hash('sha256', $pdf), $result['output_hash']);
            Assert::same($pdf, file_get_contents($root . '/' . $key));
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());

            $storedJob = $db->query(
                'SELECT STATUS, ATTEMPTS, STORAGE_KEY, OUTPUT_HASH FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);
            $doc = $db->query(
                'SELECT PATH_FITXER, HASH_FITXER FROM factura_documents'
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('COMPLETED', $storedJob['STATUS']);
            Assert::same(2, (int) $storedJob['ATTEMPTS']);
            Assert::same($key, $storedJob['STORAGE_KEY']);
            Assert::same($key, $doc['PATH_FITXER']);
            Assert::same(hash('sha256', $pdf), $storedJob['OUTPUT_HASH']);
            Assert::same($storedJob['OUTPUT_HASH'], $doc['HASH_FITXER']);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testInvalidOrphanPdfIsNotReRenderedOrRegistered(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|INVALID-PUBLISHED',
            ])
        );
        $queued = (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:INVALID-PUBLISHED'
        );
        $stmt = $db->prepare('SELECT * FROM document_job WHERE ID = ?');
        $stmt->execute([(int) $queued['document_job_id']]);
        $job = $stmt->fetch(\PDO::FETCH_ASSOC);
        $key = 'factures/' . strtolower((string) $job['UUID_FACTURA']) . '/pdf/'
            . substr(hash('sha256', (string) $job['GENERATOR_VERSION']), 0, 16)
            . '-' . strtolower((string) $job['UUID_JOB']) . '.pdf';
        $root = $this->temporaryDirectory();

        try {
            $writer = new PrivateDocumentWriter($root);
            $writer->writeVerified($key, '%PDF-1.4 incomplete');
            $renderer = new class implements FiscalDocumentRendererInterface {
                public bool $called = false;
                public function render(array $snapshot, array $job): array
                {
                    $this->called = true;
                    throw new \RuntimeException('Should not replace published bytes');
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                $writer,
                new DocumentRepository()
            );
            $result = $processor->processNext();
            Assert::same(false, $result['ok']);
            Assert::same('RETRY', $result['status']);
            Assert::same(false, $renderer->called);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            Assert::same('%PDF-1.4 incomplete', file_get_contents($root . '/' . $key));
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testConcurrentPublicationKeepsWinningImmutableBytes(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|CONCURRENT-PUBLISH',
            ])
        );
        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:CONCURRENT-PUBLISH'
        );
        $root = $this->temporaryDirectory();
        $winningPdf = "%PDF-1.4 winning immutable bytes\n%%EOF";
        try {
            $physical = new PrivateDocumentWriter($root);
            $racingWriter = new class($physical, $winningPdf) implements DocumentStorageWriterInterface {
                private bool $inserted = false;
                public function __construct(
                    private PrivateDocumentWriter $physical,
                    private string $original
                ) {
                }
                public function readVerifiedIfExists(string $storageKey): ?array
                {
                    return $this->physical->readVerifiedIfExists($storageKey);
                }
                public function writeVerified(string $storageKey, string $contents): array
                {
                    if (!$this->inserted) {
                        $this->inserted = true;
                        $this->physical->writeVerified($storageKey, $this->original);
                    }
                    return $this->physical->writeVerified($storageKey, $contents);
                }
            };
            $renderer = new class implements FiscalDocumentRendererInterface {
                public int $calls = 0;
                public function render(array $snapshot, array $job): array
                {
                    $this->calls++;
                    return [
                        'contents' => "%PDF-1.4 losing renderer bytes\n%%EOF",
                        'extension' => 'pdf',
                    ];
                }
            };
            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                $racingWriter,
                new DocumentRepository()
            );
            $result = $processor->processNext();
            Assert::same(true, $result['ok']);
            Assert::same(true, $result['storage_reused']);
            Assert::same(1, $renderer->calls);
            Assert::same(hash('sha256', $winningPdf), $result['output_hash']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            Assert::same($winningPdf, file_get_contents($root . '/' . $result['storage_key']));
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRecoveredJobRejectsCompletionAndFailureFromOlderAttempt(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|LEASE',
            ])
        );

        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:WORKER-LEASE'
        );

        $jobs = new DocumentJobRepository();
        $firstNow = new \DateTimeImmutable('2026-10-02 10:00:00', new \DateTimeZone('Europe/Madrid'));
        $first = (new TransactionRunner($db))->run(
            fn (\PDO $connection): ?array => $jobs->claimNext($connection, $firstNow)
        );

        Assert::same(1, (int) $first['ATTEMPTS']);
        Assert::same('PROCESSING', $first['STATUS']);

        $secondNow = $firstNow->modify('+20 minutes');
        $recovered = (new TransactionRunner($db))->run(
            fn (\PDO $connection): int => $jobs->recoverStaleProcessing(
                $connection,
                60,
                $secondNow
            )
        );
        Assert::same(1, $recovered);

        $second = (new TransactionRunner($db))->run(
            fn (\PDO $connection): ?array => $jobs->claimNext($connection, $secondNow)
        );

        Assert::same(2, (int) $second['ATTEMPTS']);
        Assert::same('PROCESSING', $second['STATUS']);
        Assert::same($first['UUID_JOB'], $second['UUID_JOB']);

        $document = (new DocumentRepository())->registerDocument(
            $db,
            $invoice['uuid_factura'],
            'PDF',
            'factures/lease-test.pdf',
            '%PDF-1.4 lease-test',
            'READY'
        );

        Assert::throws(\Prisma\Sif\Exception\SifException::class, function () use (
            $db,
            $jobs,
            $first,
            $document
        ): void {
            $jobs->complete(
                $db,
                (int) $first['ID'],
                (int) $first['ATTEMPTS'],
                (int) $document['document_id'],
                'factures/lease-test.pdf',
                (string) $document['hash']
            );
        }, 409);

        Assert::throws(\Prisma\Sif\Exception\SifException::class, function () use (
            $db,
            $jobs,
            $first
        ): void {
            $jobs->fail(
                $db,
                (int) $first['ID'],
                (int) $first['ATTEMPTS'],
                'stale worker must not mutate the current lease',
                60
            );
        }, 409);

        $current = $jobs->findById($db, (int) $second['ID']);
        Assert::same('PROCESSING', $current['STATUS']);
        Assert::same(2, (int) $current['ATTEMPTS']);

        $failed = $jobs->fail(
            $db,
            (int) $second['ID'],
            (int) $second['ATTEMPTS'],
            'current worker retry',
            60,
            $secondNow
        );
        Assert::same('RETRY', $failed['STATUS']);
        Assert::same(2, (int) $failed['ATTEMPTS']);
    }

    public function testTamperedFiscalSnapshotIsRejectedBeforeRendererRuns(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|TAMPERED-SNAPSHOT',
            ])
        );

        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:TAMPERED-SNAPSHOT'
        );

        $db->prepare(
            "UPDATE factura_registres
             SET PAYLOAD_JSON = ?
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'"
        )->execute([
            json_encode([
                'uuid_factura' => $invoice['uuid_factura'],
                'num_visible' => $invoice['num_visible'],
                'tampered' => true,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $invoice['uuid_factura'],
        ]);

        $root = $this->temporaryDirectory();

        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public bool $called = false;

                public function render(array $snapshot, array $job): array
                {
                    $this->called = true;

                    return [
                        'contents' => '%PDF-1.4 must-not-be-rendered',
                        'extension' => 'pdf',
                    ];
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                1,
                10
            );

            $result = $processor->processNext();

            Assert::same(false, $result['ok']);
            Assert::same('RETRY', $result['status']);
            Assert::same(false, $renderer->called);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

            $job = $db->query(
                'SELECT STATUS, ATTEMPTS, LAST_ERROR
                 FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same('RETRY', $job['STATUS']);
            Assert::same(1, (int) $job['ATTEMPTS']);
            Assert::stringContainsString(
                'Immutable fiscal payload hash mismatch',
                (string) $job['LAST_ERROR']
            );
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testStaleLeaseAtMaxAttemptsBecomesErrorAndOpensIncidentWithoutRendering(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|STALE-TERMINAL',
            ])
        );

        $queued = (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:WORKER-STALE-TERMINAL'
        );

        $db->prepare(
            "UPDATE document_job
             SET STATUS = 'PROCESSING', ATTEMPTS = MAX_ATTEMPTS, LOCKED_AT = ?
             WHERE ID = ?"
        )->execute(['2026-01-01 00:00:00.000000', $queued['document_job_id']]);

        $root = $this->temporaryDirectory();

        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public bool $called = false;

                public function render(array $snapshot, array $job): array
                {
                    $this->called = true;

                    return [
                        'contents' => '%PDF-1.4 should-not-render',
                        'extension' => 'pdf',
                    ];
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                1,
                10,
                60
            );

            Assert::same(null, $processor->processNext());
            Assert::same(false, $renderer->called);

            $job = $db->query(
                'SELECT UUID_JOB, STATUS, LAST_ERROR, FINISHED_AT
                 FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('ERROR', $job['STATUS']);
            Assert::same(true, $job['FINISHED_AT'] !== null);
            Assert::stringContainsString(
                'Stale PROCESSING lease exhausted attempts',
                (string) $job['LAST_ERROR']
            );

            $incident = $db->query(
                'SELECT RESOURCE_TYPE, RESOURCE_ID, TIPUS_INCIDENCIA, ESTAT
                 FROM errors_verifactu'
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('DOCUMENT_JOB', $incident['RESOURCE_TYPE']);
            Assert::same($job['UUID_JOB'], $incident['RESOURCE_ID']);
            Assert::same('DOCUMENT_JOB_EXHAUSTED', $incident['TIPUS_INCIDENCIA']);
            Assert::same('OPEN', $incident['ESTAT']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            $journal = $db->query(
                "SELECT ACTION_TYPE, NEW_STATUS, ACTOR_ID, ACTOR_ROLE
                 FROM sif_incident_action"
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('OPEN', $journal['ACTION_TYPE']);
            Assert::same('OPEN', $journal['NEW_STATUS']);
            Assert::same('fiscal-document-worker', $journal['ACTOR_ID']);
            Assert::same('SYSTEM', $journal['ACTOR_ROLE']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());

            Assert::same(null, $processor->processNext());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRendererFailureSchedulesRetryWithoutTouchingInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|FAIL',
            ])
        );

        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:WORKER-FAIL'
        );

        $root = $this->temporaryDirectory();

        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    throw new \RuntimeException('synthetic renderer failure');
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                1,
                10
            );

            $result = $processor->processNext();

            Assert::same(false, $result['ok']);
            Assert::same('RETRY', $result['status']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_documents')->fetchColumn());

            $job = $db->query(
                'SELECT STATUS, ATTEMPTS, NEXT_ATTEMPT_AT, LAST_ERROR
                 FROM document_job'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same('RETRY', $job['STATUS']);
            Assert::same(1, (int) $job['ATTEMPTS']);
            Assert::same(true, $job['NEXT_ATTEMPT_AT'] !== null);
            Assert::stringContainsString('synthetic renderer failure', (string) $job['LAST_ERROR']);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testExhaustedRendererFailureOpensIdempotentIncident(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-WORKER|INCIDENT',
            ])
        );

        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $invoice['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:WORKER-INCIDENT'
        );
        $db->exec('UPDATE document_job SET MAX_ATTEMPTS = 1');

        $root = $this->temporaryDirectory();

        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    throw new \RuntimeException('synthetic terminal renderer failure');
                }
            };

            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                1,
                10
            );

            $result = $processor->processNext();

            Assert::same(false, $result['ok']);
            Assert::same('ERROR', $result['status']);
            Assert::same(true, (int) $result['incident_id'] > 0);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());

            $incident = $db->query(
                'SELECT UUID_FACTURA, RESOURCE_TYPE, RESOURCE_ID, TIPUS_INCIDENCIA,
                        SEVERITY, IDEMPOTENCY_KEY, REASON_CODE, ESTAT
                 FROM errors_verifactu'
            )->fetch(\PDO::FETCH_ASSOC);
            $job = $db->query('SELECT UUID_JOB, STATUS FROM document_job')->fetch(\PDO::FETCH_ASSOC);

            Assert::same($invoice['uuid_factura'], $incident['UUID_FACTURA']);
            Assert::same('DOCUMENT_JOB', $incident['RESOURCE_TYPE']);
            Assert::same($job['UUID_JOB'], $incident['RESOURCE_ID']);
            Assert::same('DOCUMENT_JOB_EXHAUSTED', $incident['TIPUS_INCIDENCIA']);
            Assert::same('HIGH', $incident['SEVERITY']);
            Assert::same('DOCUMENT_JOB_ERROR|' . $job['UUID_JOB'], $incident['IDEMPOTENCY_KEY']);
            Assert::same('DOCUMENT_RETRIES_EXHAUSTED', $incident['REASON_CODE']);
            Assert::same('OPEN', $incident['ESTAT']);
            Assert::same('ERROR', $job['STATUS']);
            $openActions = $db->query(
                "SELECT INCIDENT_ID, ACTION_TYPE, NEW_STATUS, ACTOR_ID, ACTOR_ROLE
                 FROM sif_incident_action"
            )->fetchAll(\PDO::FETCH_ASSOC);
            Assert::same(1, count($openActions));
            Assert::same((int) $result['incident_id'], (int) $openActions[0]['INCIDENT_ID']);
            Assert::same('OPEN', $openActions[0]['ACTION_TYPE']);
            Assert::same('OPEN', $openActions[0]['NEW_STATUS']);
            Assert::same('fiscal-document-worker', $openActions[0]['ACTOR_ID']);
            Assert::same('SYSTEM', $openActions[0]['ACTOR_ROLE']);
            Assert::same(null, $processor->processNext());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testPdfWorkerDoesNotClaimOrRecoverXmlAndQrJobs(): void
    {
        $db = TestDatabase::fresh();
        $ids = [];
        foreach (['PDF', 'XML', 'QR'] as $type) {
            $ids[$type] = $this->queuedTypedJob($db, $type, 'FILTER');
        }

        $db->prepare(
            "UPDATE document_job
             SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = '2026-01-01 00:00:00.000000'
             WHERE DOCUMENT_TYPE IN ('XML', 'QR')"
        )->execute();

        $jobs = new DocumentJobRepository();
        $now = new \DateTimeImmutable('2026-10-11 10:00:00', new \DateTimeZone('Europe/Madrid'));
        $runner = new TransactionRunner($db);
        $recovered = $runner->run(
            fn (\PDO $connection): int => $jobs->recoverStaleProcessing(
                $connection, 60, $now, 'PDF'
            )
        );
        Assert::same(0, $recovered);

        $claimed = $runner->run(
            fn (\PDO $connection): ?array => $jobs->claimNext(
                $connection, $now, 'PDF'
            )
        );
        Assert::same($ids['PDF'], (int) $claimed['ID']);

        foreach (['XML', 'QR'] as $type) {
            $stmt = $db->prepare(
                'SELECT STATUS, ATTEMPTS, LOCKED_AT FROM document_job WHERE ID = ?'
            );
            $stmt->execute([$ids[$type]]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            Assert::same('PROCESSING', $row['STATUS']);
            Assert::same(1, (int) $row['ATTEMPTS']);
            Assert::same('2026-01-01 00:00:00.000000', $row['LOCKED_AT']);
        }
    }

    public function testPdfRecoveryAtMaxAttemptsDoesNotTerminalizeXmlOrQr(): void
    {
        $db = TestDatabase::fresh();
        $ids = [];
        foreach (['PDF', 'XML', 'QR'] as $type) {
            $ids[$type] = $this->queuedTypedJob($db, $type, 'TERMINAL');
            $db->prepare(
                "UPDATE document_job
                 SET STATUS = 'PROCESSING',
                     ATTEMPTS = MAX_ATTEMPTS,
                     LOCKED_AT = '2026-01-01 00:00:00.000000'
                 WHERE ID = ?"
            )->execute([$ids[$type]]);
        }

        $jobs = new DocumentJobRepository();
        $now = new \DateTimeImmutable('2026-10-11 11:00:00', new \DateTimeZone('Europe/Madrid'));
        $recovered = (new TransactionRunner($db))->run(
            fn (\PDO $connection): int => $jobs->recoverStaleProcessing(
                $connection, 60, $now, 'PDF'
            )
        );
        Assert::same(1, $recovered);

        foreach (['PDF', 'XML', 'QR'] as $type) {
            $stmt = $db->prepare(
                'SELECT STATUS, ATTEMPTS, LOCKED_AT FROM document_job WHERE ID = ?'
            );
            $stmt->execute([$ids[$type]]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            Assert::same($type === 'PDF' ? 'ERROR' : 'PROCESSING', $row['STATUS']);
            Assert::same($type === 'PDF' ? null : '2026-01-01 00:00:00.000000', $row['LOCKED_AT']);
            Assert::same(true, (int) $row['ATTEMPTS'] > 0);
        }
    }

    public function testPdfWorkerReportsOnlyPdfTerminalIncidents(): void
    {
        $db = TestDatabase::fresh();
        $ids = [];
        foreach (['PDF', 'XML', 'QR'] as $type) {
            $ids[$type] = $this->queuedTypedJob($db, $type, 'INCIDENT');
            $db->prepare(
                "UPDATE document_job
                 SET STATUS = 'ERROR',
                     ATTEMPTS = MAX_ATTEMPTS,
                     LAST_ERROR = 'synthetic terminal incident',
                     FINISHED_AT = '2026-10-11 09:00:00.000000'
                 WHERE ID = ?"
            )->execute([$ids[$type]]);
        }

        $root = $this->temporaryDirectory();
        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    throw new \RuntimeException('No rendering expected for terminal jobs');
                }
            };
            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                documentTypeFilter: 'PDF'
            );
            Assert::same(null, $processor->processNext());

            $rows = $db->query(
                "SELECT j.DOCUMENT_TYPE
                 FROM errors_verifactu e
                 JOIN document_job j ON e.RESOURCE_ID = j.UUID_JOB
                 WHERE e.RESOURCE_TYPE = 'DOCUMENT_JOB'"
            )->fetchAll(\PDO::FETCH_COLUMN);
            Assert::same(['PDF'], $rows);

            Assert::same(null, $processor->processNext());
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM errors_verifactu'
            )->fetchColumn());
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testPdfProcessorEndToEndKeepsOtherTypedLeasesUntouched(): void
    {
        $db = TestDatabase::fresh();
        $ids = [];
        foreach (['PDF', 'XML', 'QR'] as $type) {
            $ids[$type] = $this->queuedTypedJob($db, $type, 'PROCESSOR');
        }
        $db->prepare(
            "UPDATE document_job
             SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = '2026-01-01 00:00:00.000000'
             WHERE DOCUMENT_TYPE IN ('XML', 'QR')"
        )->execute();

        $root = $this->temporaryDirectory();
        try {
            $renderer = new class implements FiscalDocumentRendererInterface {
                public function render(array $snapshot, array $job): array
                {
                    return [
                        'contents' => '%PDF-1.4 typed-worker-' . $job['UUID_JOB'],
                        'extension' => 'pdf',
                    ];
                }
            };
            $processor = new FiscalDocumentJobProcessor(
                $db,
                new TransactionRunner($db),
                new DocumentJobRepository(),
                $renderer,
                new PrivateDocumentWriter($root),
                new DocumentRepository(),
                documentTypeFilter: 'PDF'
            );

            $result = $processor->processNext();
            Assert::same(true, $result['ok']);
            Assert::same('COMPLETED', $result['status']);
            Assert::same('PDF', $result['document_type']);
            Assert::same($ids['PDF'], (int) $result['job_id']);
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM factura_documents'
            )->fetchColumn());
            Assert::same(0, (int) $db->query(
                'SELECT COUNT(*) FROM errors_verifactu'
            )->fetchColumn());

            foreach (['XML', 'QR'] as $type) {
                $stmt = $db->prepare(
                    'SELECT STATUS, ATTEMPTS, LOCKED_AT
                     FROM document_job WHERE ID = ?'
                );
                $stmt->execute([$ids[$type]]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                Assert::same('PROCESSING', $row['STATUS']);
                Assert::same(1, (int) $row['ATTEMPTS']);
                Assert::same('2026-01-01 00:00:00.000000', $row['LOCKED_AT']);
            }
            Assert::same(null, $processor->processNext());
        } finally {
            $this->removeDirectory($root);
        }
    }

    private function queuedTypedJob(\PDO $db, string $documentType, string $scenario): int
    {
        $originId = match ($documentType) {
            'PDF' => 1101,
            'XML' => 1102,
            'QR' => 1103,
            default => throw new \InvalidArgumentException('Unsupported test document type'),
        };
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-TYPE|' . $scenario . '|' . $documentType,
                'lines' => [['source_id' => $originId]],
                'relations' => [[
                    'source_id' => $originId,
                    'idpag' => $originId,
                    'ds_order' => (string) (900000 + $originId),
                ]],
            ])
        );
        // Emission now creates its own PDF outbox job. These fixtures isolate
        // the worker's type filter, so retain only the explicit typed test job.
        // Otherwise XML/QR fixtures also inject unrelated pending PDF work.
        $db->prepare(
            "DELETE FROM document_job
             WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF' AND STATUS = 'PENDING'"
        )->execute([$invoice['uuid_factura']]);
        $queued = (new TransactionRunner($db))->run(
            fn (\PDO $connection): array => (new DocumentJobRepository())->ensurePending(
                $connection,
                $invoice['uuid_factura'],
                $documentType,
                'test-document-' . strtolower($documentType) . '-v1',
                'TEST-DOCUMENT|' . $scenario . '|' . $documentType
            )
        );
        return (int) $queued['document_job_id'];
    }

    private function temporaryDirectory(): string
    {
        $root = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'sif-document-worker-'
            . bin2hex(random_bytes(8));

        if (!mkdir($root, 0700, true) && !is_dir($root)) {
            throw new \RuntimeException('Could not create test document directory');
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
