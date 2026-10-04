<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\VerifactuQrUrlBuilder;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\{DocumentJobRepository, DocumentRepository, InvoiceReadRepository};
use Prisma\Sif\Service\{
    CommandPdfRenderer,
    FiscalDocumentWorker,
    FiscalInvoiceHtmlBuilder,
    PrivateDocumentStore,
    QrCodeDecoderVerifier,
    QrCodeRenderer
};

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Fiscal document worker requires CLI.\n");
    exit(1);
}

$environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT')));
if (!in_array($environment, ['PREPROD', 'PREPRODUCTION', 'PROD', 'PRODUCTION'], true)) {
    fwrite(STDERR, "Fiscal document generation is enabled only in PREPRODUCTION/PRODUCTION.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $documents = $config['documents'] ?? [];
    $root = (string) ($documents['root'] ?? '');
    if ($root === '') {
        throw new RuntimeException('SIF_DOCUMENT_ROOT is not configured.');
    }

    $db = ConnectionFactory::make($config);
    $worker = new FiscalDocumentWorker(
        $db,
        new DocumentJobRepository(),
        new InvoiceReadRepository(),
        new DocumentRepository(),
        new PrivateDocumentStore($root, (int) ($documents['max_bytes'] ?? 20971520)),
        new QrCodeRenderer((string) ($documents['qrencode_bin'] ?? 'qrencode')),
        new QrCodeDecoderVerifier((string) ($documents['zbarimg_bin'] ?? 'zbarimg')),
        new FiscalInvoiceHtmlBuilder(
            (string) ($config['issuer']['name'] ?? ''),
            (string) ($config['issuer']['nif'] ?? '')
        ),
        new CommandPdfRenderer((string) ($documents['wkhtmltopdf_bin'] ?? 'wkhtmltopdf')),
        new VerifactuQrUrlBuilder(),
        (int) ($documents['base_retry_seconds'] ?? 60),
        (int) ($documents['max_retry_seconds'] ?? 3600),
        (string) ($config['env'] ?? $environment),
        (string) ($config['issuer']['nif'] ?? getenv('SIF_ISSUER_NIF') ?: '')
    );

    $recover = in_array('--recover-stale', $argv, true);
    if ($recover) {
        $worker->recoverStaleLocks((int) ($documents['stale_lock_seconds'] ?? 900));
    }

    $result = $worker->runOnce(false);
    echo json_encode(
        $result,
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, "Fiscal document worker failed; inspect private document queue/evidence.\n");
    exit(1);
}
