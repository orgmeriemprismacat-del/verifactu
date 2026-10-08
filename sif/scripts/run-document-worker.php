<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\DompdfPdfEngine;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\QrencodeCliPngEncoder;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];

    $root = trim((string) ($documents['root'] ?? ''));
    if ($root === '') {
        throw new RuntimeException('SIF_DOCUMENT_ROOT is required');
    }

    $db = ConnectionFactory::make($config);
    $renderer = new VerifactuFiscalPdfRenderer(
        new DompdfPdfEngine(($documents['dompdf_autoload'] ?? '') ?: null),
        new QrencodeCliPngEncoder((string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode')),
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        (string) ($issuer['nif'] ?? ''),
        (string) ($issuer['name'] ?? ''),
        (int) ($documents['qr_size_mm'] ?? 35),
        [
            'address' => (string) ($issuer['address'] ?? ''),
            'postal_code' => (string) ($issuer['postal_code'] ?? ''),
            'city' => (string) ($issuer['city'] ?? ''),
            'province' => (string) ($issuer['province'] ?? ''),
            'country' => (string) ($issuer['country'] ?? ''),
        ]
    );

    $processor = new FiscalDocumentJobProcessor(
        $db,
        new TransactionRunner($db),
        new DocumentJobRepository(),
        $renderer,
        new PrivateDocumentWriter(
            $root,
            (int) ($documents['max_bytes'] ?? 20971520)
        ),
        new DocumentRepository()
    );

    $result = $processor->processNext();
    echo json_encode(
        $result ?? ['ok' => true, 'status' => 'IDLE'],
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit(($result === null || ($result['ok'] ?? false)) ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, "Document worker failed: " . $error->getMessage() . "\n");
    exit(1);
}
