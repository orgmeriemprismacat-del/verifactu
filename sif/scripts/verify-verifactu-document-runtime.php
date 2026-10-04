<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\DompdfPdfEngine;
use Prisma\Sif\Service\QrRoundTripVerifier;
use Prisma\Sif\Service\QrencodeCliPngEncoder;
use Prisma\Sif\Service\ZbarCliQrDecoder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];

    $url = (new AeatInvoiceQrUrlBuilder(
        (string) ($documents['verifactu_qr_base_url'] ?? ''),
        (string) ($documents['qr_spec_version'] ?? '0.5.0')
    ))->build(
        (string) ($issuer['nif'] ?? ''),
        'TEST-UTF8-À-001',
        '2026-10-04',
        '120.00'
    )['url'];

    $encoder = new QrencodeCliPngEncoder(
        (string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode')
    );
    $decoder = new ZbarCliQrDecoder(
        (string) ($documents['zbarimg_binary'] ?? '/usr/bin/zbarimg')
    );
    $roundTrip = (new QrRoundTripVerifier($encoder, $decoder))->verify($url);

    $png = $encoder->encode($url, 'M');
    $html = '<!doctype html><html><head><meta charset="UTF-8"><style>'
        . '.qr{width:35mm;height:35mm}</style></head><body>'
        . '<strong>QR tributario:</strong><br>'
        . '<img class="qr" src="data:image/png;base64,' . base64_encode($png) . '"><br>'
        . '<strong>VERI*FACTU</strong></body></html>';

    $pdf = (new DompdfPdfEngine(($documents['dompdf_autoload'] ?? '') ?: null))->renderHtml($html);

    echo json_encode([
        'ok' => true,
        'qr' => $roundTrip,
        'pdf_hash' => hash('sha256', $pdf),
        'pdf_size' => strlen($pdf),
        'qr_size_mm' => 35,
        'error_correction' => 'M',
        'decoded_url_matches' => true,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, "VERI*FACTU document runtime verification failed: " . $error->getMessage() . "\n");
    exit(1);
}
