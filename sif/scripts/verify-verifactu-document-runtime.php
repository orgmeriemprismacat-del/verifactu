<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\QrCodePngEncoderFactory;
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

    $zbarBinary = trim((string) ($documents['zbarimg_binary'] ?? '/usr/bin/zbarimg'));
    if ($zbarBinary === '' || !is_file($zbarBinary) || !is_executable($zbarBinary)) {
        fwrite(STDERR, "Independent QR decoding via zbarimg is unavailable in CLI.\\n");
        fwrite(STDERR, "No package installation is required: run the HTTPS maintenance verifier to complete decoding with bundled browser jsQR.\\n");
        fwrite(STDERR, "CLI result is NOT VERIFIED (not a QR/PDF/storage failure).\\n");
        exit(2);
    }

    $verifier = new VerifactuDocumentRuntimeVerifier(
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        QrCodePngEncoderFactory::fromConfig($documents),
        new ZbarCliQrDecoder($zbarBinary),
        PdfEngineFactory::fromConfig($documents),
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
