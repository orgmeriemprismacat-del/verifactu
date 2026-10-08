<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\DompdfPdfEngine;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\QrencodeCliPngEncoder;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = (string) ($config['env'] ?? 'local');
    if ($env === 'production') {
        fwrite(STDERR, "Refusing UC-004 fiscal PDF runtime verification with SIF_ENV=production.\n");
        exit(1);
    }

    $documents = is_array($config['documents'] ?? null) ? $config['documents'] : [];
    $issuer = is_array($config['issuer'] ?? null) ? $config['issuer'] : [];

    $root = trim((string) ($documents['root'] ?? ''));
    if ($root === '') {
        throw new RuntimeException('SIF_DOCUMENT_ROOT is required');
    }

    $renderer = new VerifactuFiscalPdfRenderer(
        new DompdfPdfEngine(($documents['dompdf_autoload'] ?? '') ?: null),
        new QrencodeCliPngEncoder(
            (string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode')
        ),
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

    $issuedAt = date('Y-m-d H:i:s');
    $snapshot = [
        'invoice' => [
            'num_visible' => 'TEST-UC004-PDF-001',
            'issued_at' => $issuedAt,
            'type' => 'F1',
        ],
        'payload' => [
            'billing' => [
                'name' => 'Destinatari sintetic UC-004',
                'nif' => '12345678Z',
                'address' => 'Carrer de prova 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
                'email' => 'runtime@example.test',
            ],
            'totals' => [
                'import_base' => '120.00',
                'discount' => '0.00',
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '120.00',
            ],
            'lines' => [[
                'concept' => 'Curs sintetic de verificacio UC-004',
                'detail' => 'Document runtime sense dades reals',
                'quantity' => '1.00',
                'unit_price' => '120.00',
                'base' => '120.00',
                'import_base' => '120.00',
                'discount_amount' => '0.00',
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '120.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 999999999,
            ]],
            'fiscal_snapshot' => [
                'issuer' => [
                    'name' => (string) ($issuer['name'] ?? ''),
                    'nif' => (string) ($issuer['nif'] ?? ''),
                    'address' => (string) ($issuer['address'] ?? ''),
                    'postal_code' => (string) ($issuer['postal_code'] ?? ''),
                    'city' => (string) ($issuer['city'] ?? ''),
                    'province' => (string) ($issuer['province'] ?? ''),
                    'country' => (string) ($issuer['country'] ?? ''),
                ],
            ],
        ],
    ];

    $rendered = $renderer->render(
        $snapshot,
        [
            'DOCUMENT_TYPE' => 'PDF',
            'UUID_FACTURA' => '00000000-0000-4000-8000-000000000004',
            'UUID_JOB' => '00000000-0000-4000-8000-000000000005',
        ]
    );

    $pdf = (string) ($rendered['contents'] ?? '');
    if (!str_starts_with($pdf, '%PDF-')) {
        throw new RuntimeException('UC-004 fiscal renderer did not produce PDF bytes');
    }

    $nonce = bin2hex(random_bytes(8));
    $storageKey = 'runtime-checks/uc004-fiscal-preview-' . $nonce . '.pdf';
    $writer = new PrivateDocumentWriter(
        $root,
        (int) ($documents['max_bytes'] ?? 20971520)
    );
    $store = new PrivateDocumentStore(
        $root,
        (int) ($documents['max_bytes'] ?? 20971520)
    );

    $written = $writer->writeVerified($storageKey, $pdf);
    $read = $store->readVerified(
        (string) ($written['storage_key'] ?? ''),
        (string) ($written['hash'] ?? '')
    );

    $expectedHash = hash('sha256', $pdf);
    $actualHash = hash('sha256', $read);
    if (!hash_equals($expectedHash, $actualHash)) {
        throw new RuntimeException('UC-004 fiscal PDF storage round-trip hash mismatch');
    }

    $keep = in_array('--keep-preview', array_slice($argv, 1), true);
    $removed = false;
    if (!$keep) {
        $resolvedRoot = realpath($root);
        if ($resolvedRoot === false) {
            throw new RuntimeException('Could not resolve private document root');
        }

        $target = rtrim($resolvedRoot, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);

        $removed = !is_file($target) || @unlink($target);
        $directory = dirname($target);
        if (is_dir($directory)) {
            @rmdir($directory);
        }

        if (!$removed) {
            throw new RuntimeException('Could not remove UC-004 runtime preview');
        }
    }

    echo json_encode([
        'ok' => true,
        'environment' => $env,
        'scope' => 'UC004_FISCAL_PDF_RUNTIME',
        'production_authorized' => false,
        'checks' => [
            'actual_verifactu_fiscal_renderer_used' => true,
            'real_dompdf_used' => true,
            'real_qrencode_used' => true,
            'pdf_generated' => true,
            'private_storage_write_read_hash_match' => true,
            'synthetic_data_only' => true,
        ],
        'pdf' => [
            'hash' => $actualHash,
            'size' => strlen($read),
            'generator_version' => (string) ($documents['generator_version'] ?? ''),
        ],
        'preview' => [
            'kept' => $keep,
            'storage_key' => $keep ? $storageKey : null,
            'removed' => $keep ? false : $removed,
        ],
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;

    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, "UC-004 fiscal PDF runtime verification failed: " . $error->getMessage() . "\n");
    exit(1);
}
