<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Database\{ConnectionFactory, TransactionRunner};
use Prisma\Sif\Repository\{DocumentJobRepository, DocumentRepository};
use Prisma\Sif\Service\{
    AeatInvoiceQrUrlBuilder,
    FiscalDocumentJobProcessor,
    NativeFiscalDocumentRenderer,
    PrivateDocumentWriter
};

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
if (!in_array($environment, ['preproduction', 'production'], true)) {
    fwrite(STDERR, "Fiscal document worker requires preproduction or production.\n");
    exit(1);
}

$documents = $config['documents'] ?? [];
$issuer = $config['issuer'] ?? [];
$documentRoot = trim((string) ($documents['root'] ?? ''));
if ($documentRoot === '') {
    fwrite(STDERR, "SIF_DOCUMENT_ROOT is required.\n");
    exit(1);
}

try {
    $db = ConnectionFactory::make($config);
    $renderer = new NativeFiscalDocumentRenderer(
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        (string) ($issuer['nif'] ?? ''),
        (string) ($issuer['name'] ?? ''),
        (string) ($documents['qrencode_binary'] ?? 'qrencode'),
        (string) ($documents['zbarimg_binary'] ?? 'zbarimg'),
        (float) ($documents['qr_size_mm'] ?? 36.0),
        (float) ($documents['qr_quiet_zone_mm'] ?? 6.0)
    );
    $renderer->assertRuntimeReady();

    $processor = new FiscalDocumentJobProcessor(
        $db,
        new TransactionRunner($db),
        new DocumentJobRepository(),
        $renderer,
        new PrivateDocumentWriter(
            $documentRoot,
            (int) ($documents['max_bytes'] ?? 20971520),
            (string) ($documents['public_root'] ?? '')
        ),
        new DocumentRepository()
    );

    $limit = 1;
    foreach ($argv as $arg) {
        if (str_starts_with((string) $arg, '--limit=')) {
            $limit = max(1, min(100, (int) substr((string) $arg, 8)));
        }
    }

    $results = [];
    for ($i = 0; $i < $limit; $i++) {
        $result = $processor->processNext();
        if ($result === null) {
            break;
        }
        $results[] = $result;
        if (($result['ok'] ?? false) !== true) {
            break;
        }
    }

    echo json_encode([
        'ok' => !array_filter($results, static fn (array $row): bool => ($row['ok'] ?? false) !== true),
        'processed' => count($results),
        'results' => $results,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;

    exit(array_filter($results, static fn (array $row): bool => ($row['ok'] ?? false) !== true) ? 1 : 0);
} catch (\Throwable $error) {
    fwrite(STDERR, "Fiscal document worker failed; inspect private document job/error evidence.\n");
    exit(1);
}
