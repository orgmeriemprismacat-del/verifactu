<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\DompdfPdfEngine;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\QrencodeCliPngEncoder;
use Prisma\Sif\Service\VerifactuDocumentRuntimeVerifier;
use Prisma\Sif\Service\ZbarCliQrDecoder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];

    $storageRoot = trim((string) ($documents['root'] ?? ''));
    $maxBytes = (int) ($documents['max_bytes'] ?? 20971520);

    $verifier = new VerifactuDocumentRuntimeVerifier(
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        new QrencodeCliPngEncoder(
            (string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode')
        ),
        new ZbarCliQrDecoder(
            (string) ($documents['zbarimg_binary'] ?? '/usr/bin/zbarimg')
        ),
        new DompdfPdfEngine(($documents['dompdf_autoload'] ?? '') ?: null),
        new PrivateDocumentWriter($storageRoot, $maxBytes),
        new PrivateDocumentStore($storageRoot, $maxBytes),
        (string) ($issuer['nif'] ?? ''),
        (int) ($documents['qr_size_mm'] ?? 35),
        $storageRoot,
        dirname(__DIR__) . '/public'
    );

    echo json_encode(
        $verifier->verify(),
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    ), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, "VERI*FACTU document runtime verification failed: " . $error->getMessage() . "\n");
    exit(1);
}
