<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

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

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$stage = 'CONFIG';
try {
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
    $stage = 'RENDERER_SETUP';
    $renderer = new VerifactuFiscalPdfRenderer(
        PdfEngineFactory::fromConfig($documents),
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
    echo json_encode([
        'ok' => $failed === 0,
        'status' => $failed > 0 ? 'BATCH_REVIEW'
            : ($processed > 0 ? 'BATCH_COMPLETED' : 'IDLE'),
        'batch_limit' => 10,
        'selected' => $selected,
        'processed' => $processed,
        'failed' => $failed,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;

    exit($failed === 0 ? 0 : 1);
} catch (Throwable $error) {
    // Do not expose private document paths, SQL errors, invoice content or
    // renderer exceptions in cron output. Only phase-level diagnostics.
    $safeStage = in_array($stage, [
        'CONFIG','PRIVATE_STORAGE','SIF_DATABASE','TRANSITIONAL_BACKLOG',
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
