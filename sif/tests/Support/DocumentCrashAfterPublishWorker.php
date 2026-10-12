<?php

declare(strict_types=1);

// Integration child process: published bytes survive exit(92) before SQL
// registerDocument/complete. Only run from the isolated sif_test* suite.
if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\TfpdfPdfEngine;
use Prisma\Sif\Tests\Support\TestDatabase;

$db = TestDatabase::connect(); // Enforces SIF_ENV=test + localhost sif_test*.
$root = (string) $argv[1];
$private = new PrivateDocumentWriter($root);
$sifRoot = dirname(__DIR__, 2);
$pdfEngine = new TfpdfPdfEngine(
    $sifRoot . '/vendor/tfpdf/tfpdf.php',
    $sifRoot . '/vendor/tfpdf/font/unifont'
);

$renderer = new class($pdfEngine) implements FiscalDocumentRendererInterface {
    public function __construct(private TfpdfPdfEngine $engine)
    {
    }

    public function render(array $snapshot, array $job): array
    {
        $html = '<!doctype html><html><body>'
            . '<h1>Factura recuperable ' . htmlspecialchars(
                (string) ($snapshot['invoice']['num_visible'] ?? ''),
                ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
            ) . '</h1><p>PDF real tFPDF. Crash abans del commit.</p></body></html>';
        return [
            'contents' => $this->engine->renderHtml($html),
            'extension' => 'pdf',
        ];
    }
};

$crashStorage = new class($private) implements DocumentStorageWriterInterface {
    public function __construct(private PrivateDocumentWriter $physical)
    {
    }

    public function readVerifiedIfExists(string $storageKey): ?array
    {
        return $this->physical->readVerifiedIfExists($storageKey);
    }

    public function writeVerified(string $storageKey, string $contents): array
    {
        $this->physical->writeVerified($storageKey, $contents);
        // Abrupt process death: original file is published, but the worker
        // has not entered its DB registerDocument/complete transaction.
        exit(92);
    }
};

(new FiscalDocumentJobProcessor(
    $db,
    new TransactionRunner($db),
    new DocumentJobRepository(),
    $renderer,
    $crashStorage,
    new DocumentRepository(),
    1,
    10,
    60,
    null,
    null,
    'PDF'
))->processNext();

// Reaching here means the expected crash window was not exercised.
exit(3);
