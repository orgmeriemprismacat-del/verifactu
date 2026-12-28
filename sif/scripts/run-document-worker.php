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
        (int) ($documents['qr_size_mm'] ?? 35)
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

    $stage = 'DOCUMENT_QUEUE';
    $result = $processor->processNext();
    echo json_encode(
        $result ?? ['ok' => true, 'status' => 'IDLE'],
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit(($result === null || ($result['ok'] ?? false)) ? 0 : 1);
} catch (Throwable $error) {
    // Do not expose private document paths, SQL errors, invoice content or
    // renderer exceptions in cron output. Only phase-level diagnostics.
    $safeStage = in_array($stage, [
        'BOOTSTRAP','CONFIG','PRIVATE_STORAGE','SIF_DATABASE','DATABASE_IDENTITY','PDF_RUNTIME_SETUP',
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
