<?php

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\QrCodePngEncoderFactory;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Service\TransitionalCronEnvironment;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$stage = 'BOOTSTRAP';
try {
    require_once dirname(__DIR__) . '/src/autoload.php';
    $stage = 'CONFIG';
    $config = require dirname(__DIR__) . '/config/sif.php';
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];

    $root = trim((string) ($documents['root'] ?? ''));
    if ($root === '') {
        throw new RuntimeException('SIF_DOCUMENT_ROOT is required');
    }

    // Enforce private custody before opening SQL, claiming a job or rendering.
    $stage = 'PRIVATE_STORAGE';
    $storage = new PrivateDocumentWriter(
        $root,
        (int) ($documents['max_bytes'] ?? 20971520),
        publicRoot: dirname(__DIR__) . '/public'
    );

    $stage = 'SIF_DATABASE';
    $db = ConnectionFactory::make($config);
    if (in_array($config['env'] ?? null, ['development', 'preproduction', 'production'], true)) {
        $stage = 'DATABASE_IDENTITY';
        TransitionalCronEnvironment::environment($config);
        TransitionalCronEnvironment::assertConnectedSif($db);
    }
    // Covers manual, before-payment and rectified native invoices even when
    // the PDF queue is empty. This is separate from document generation.
    $compatibility = getenv('SIF_LEGACY_INVOICE_COMPAT_ENABLED') === '1'
            ? \Prisma\Sif\Service\TransitionalInvoiceCompatCron::runSafely($config, $db) : ['status'=>'DISABLED'];
    $transitionalOnly = in_array($config['env'] ?? null, ['preproduction', 'production'], true)
        && getenv('SIF_AEAT_ENABLED') === '0' && getenv('SIF_FISCAL_QR_ENABLED') === '0';
    if ($transitionalOnly) {
        $stage = 'TRANSITIONAL_BACKLOG';
        // Historical QR-enabled/missing snapshots remain separate for review.
        // Fail before even the stale-claim sweeper can mutate the PDF queue.
        $unsafe = $db->query("SELECT 1 FROM document_job j
            WHERE j.DOCUMENT_TYPE = 'PDF' AND j.STATUS IN ('PENDING','RETRY','PROCESSING')
            AND NOT EXISTS (
                SELECT 1 FROM factura_registres r
                WHERE r.UUID_FACTURA = j.UUID_FACTURA AND r.TIPUS_REGISTRE = 'ALTA'
                  AND CASE WHEN JSON_VALID(r.PAYLOAD_JSON)
                      THEN JSON_TYPE(JSON_EXTRACT(r.PAYLOAD_JSON, '$.fiscal_qr_enabled')) = 'BOOLEAN'
                        AND JSON_UNQUOTE(JSON_EXTRACT(r.PAYLOAD_JSON, '$.fiscal_qr_enabled')) = 'false'
                      ELSE FALSE END
                  AND r.FISCAL_ORDER = (SELECT MIN(a.FISCAL_ORDER) FROM factura_registres a
                      WHERE a.UUID_FACTURA = j.UUID_FACTURA AND a.TIPUS_REGISTRE = 'ALTA')
            ) LIMIT 1");
        if (!$unsafe instanceof PDOStatement || $unsafe->fetchColumn() !== false) {
            throw new RuntimeException('Outstanding non-transitional PDF requires review');
        }
    }
    $stage = 'PDF_RUNTIME_SETUP';
    $engine = PdfEngineFactory::forFiscalDocuments($documents);
    $stage = 'RENDERER_SETUP';
    $renderer = new VerifactuFiscalPdfRenderer(
        $engine,
        QrCodePngEncoderFactory::lazyFromConfig($documents),
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        (string) ($issuer['nif'] ?? ''),
        (string) ($issuer['name'] ?? ''),
        (int) ($documents['qr_size_mm'] ?? 35),
        transitionalOnly: $transitionalOnly
    );

    $stage = 'PROCESSOR_SETUP';
    $processor = new FiscalDocumentJobProcessor(
        $db,
        new TransactionRunner($db),
        new DocumentJobRepository(),
        $renderer,
        $storage,
        new DocumentRepository(),
        documentTypeFilter: 'PDF'
    );

    // Immutable document jobs have independent fenced claims. Drain a bounded
    // queue per cron, never repeat a failed or ambiguous job in this invocation.
    $stage = 'DOCUMENT_QUEUE';
    $batchStarted = microtime(true);
    $selected = 0;
    $processed = 0;
    $failed = 0;
    for ($index = 0; $index < 10
        && ($index === 0 || microtime(true) - $batchStarted < 45.0); ++$index) {
        $result = $processor->processNext();
        if ($result === null) {
            break;
        }
        ++$selected;
        if (($result['ok'] ?? false) !== true
            || ($result['status'] ?? null) !== 'COMPLETED') {
            ++$failed;
            break; // Leave RETRY/ERROR/STALE to existing recovery policy.
        }
        ++$processed;
    }
    // A worker holding a lease or waiting for retry is not an empty queue.
    $queue = $db->query("SELECT
        COALESCE(SUM(STATUS = 'PROCESSING'), 0) AS INFLIGHT,
        COALESCE(SUM(STATUS IN ('PENDING','RETRY')), 0) AS PENDING,
        COALESCE(SUM(STATUS = 'ERROR'), 0) AS FAILED_EXISTING
        FROM document_job WHERE DOCUMENT_TYPE = 'PDF'")->fetch(PDO::FETCH_ASSOC);
    if (!is_array($queue)) {
        throw new RuntimeException('Unable to read PDF queue summary');
    }
    $inflight = (int) $queue['INFLIGHT'];
    $pending = (int) $queue['PENDING'];
    $failedExisting = (int) $queue['FAILED_EXISTING'];
    echo json_encode([
        'ok' => $failed === 0,
        'status' => $failed > 0 ? 'BATCH_REVIEW'
            : ($processed > 0 ? 'BATCH_COMPLETED' : ($inflight > 0 ? 'WAIT_INFLIGHT'
                : ($pending > 0 ? 'WAIT_RETRY' : ($failedExisting > 0 ? 'BATCH_REVIEW' : 'IDLE')))),
        'legacy_invoice_compat' => $compatibility,
        'batch_limit' => 10,
        'selected' => $selected,
        'processed' => $processed,
        'failed' => $failed,
        'inflight' => $inflight,
        'pending' => $pending,
        'failed_existing' => $failedExisting,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;

    exit($failed === 0 ? 0 : 1);
} catch (Throwable $error) {
    // Do not expose private document paths, SQL errors, invoice content or
    // renderer exceptions in cron output. Only phase-level diagnostics.
    $safeStage = in_array($stage, [
        'BOOTSTRAP','CONFIG','PRIVATE_STORAGE','SIF_DATABASE','DATABASE_IDENTITY','PDF_RUNTIME_SETUP','TRANSITIONAL_BACKLOG',
        'RENDERER_SETUP','PROCESSOR_SETUP','DOCUMENT_QUEUE',
    ], true) ? $stage : 'UNKNOWN';
    echo json_encode([
        'ok' => false, 'status' => 'BLOCKED_OR_FAILED',
        'stage' => $safeStage,
        'reason' => 'DOCUMENT_' . $safeStage . '_FAILED',
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    fwrite(STDERR, "Document worker blocked or failed; see private report.\n");
    exit(1);
}
