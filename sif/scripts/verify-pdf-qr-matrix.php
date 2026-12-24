<?php
declare(strict_types=1);

// Real SIF renderer -> immutable private storage -> exact PHP optical reader.
// Synthetic data only. No DB, fiscal emission, AEAT HTTP or runtime secrets.
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\PhpQrCodePngEncoder;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PdfQrReadbackVerifier;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;

$renderOnly = $argc === 3 && $argv[2] === '--render-only';
if (PHP_SAPI !== 'cli' || ($argc !== 2 && !$renderOnly)) {
    fwrite(STDERR, "Usage: php verify-pdf-qr-matrix.php <new-private-output-directory> [--render-only]\n");
    exit(2);
}
$root = $argv[1];
if (file_exists($root) || !mkdir($root, 0700, true)) {
    throw new RuntimeException('Output must be a new private directory outside public/');
}
$root = realpath($root);
$public = realpath(dirname(__DIR__) . '/public');
if ($root === $public || str_starts_with($root, $public . DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Output must be outside public/');
}
$sifRoot = dirname(__DIR__);
$issuerNif = 'G00000000';
$issuerName = 'PROVA SINTÈTICA — SENSE VALIDESA FISCAL';
$urlBuilder = new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR');
$reader = $renderOnly ? null : new PdfQrReadbackVerifier();
$writer = new PrivateDocumentWriter($root);
$store = new PrivateDocumentStore($root);
$encoder = new PhpQrCodePngEncoder($sifRoot . '/vendor/phpqrcode/phpqrcode.php');
$results = [];
foreach (['tfpdf', 'dompdf'] as $mode) {
    $documents = ['pdf_engine' => $mode, 'dompdf_autoload' => getenv('SIF_MATRIX_DOMPDF_AUTOLOAD') ?: dirname($sifRoot) . '/web/vendor/dompdf/autoload.inc.php'];
    $engine = PdfEngineFactory::fromConfig($documents);
    $renderer = new VerifactuFiscalPdfRenderer($engine, $encoder, $urlBuilder, $issuerNif, $issuerName, 35);
    foreach (['F1', 'R1-I', 'R1-S', 'F1-MULTI'] as $variant) {
    foreach ([true, false] as $qrEnabled) {
    try {
        $frozenIssuer = [
            'name' => $issuerName,
            'nif' => $issuerNif,
            'address' => 'Carrer fictici 1',
            'postal_code' => '08001',
            'city' => 'Barcelona',
            'province' => 'Barcelona',
            'country' => 'ES',
        ];

        $when = new DateTimeImmutable('2026-10-12 12:00:00', new DateTimeZone('Europe/Madrid'));
        $day = $when->format('d-m-Y');
        $number = 'TEST-À-' . $when->format('Y') . '-' . $variant . '-000001';
        $rectifying = !str_starts_with($variant, 'F1');
        $isDifference = $variant === 'R1-I';
        $base = $isDifference ? '-40.00' : ($rectifying ? '80.00' : '120.00');
        $type = $rectifying ? 'R1' : 'F1';

        $record = [
            'IDFactura' => [
                'IDEmisorFactura' => $issuerNif,
                'NumSerieFactura' => $number,
                'FechaExpedicionFactura' => $day,
            ],
            'NombreRazonEmisor' => $issuerName,
            'TipoFactura' => $type,
            'ImporteTotal' => $base,
            'CuotaTotal' => '0.00',
            'Desglose' => ['DetalleDesglose' => [[
                'Impuesto' => '01',
                'ClaveRegimen' => '01',
                'OperacionExenta' => 'E1',
                'BaseImponibleOimporteNoSujeto' => $base,
            ]]],
        ];

        $payload = [
            'type' => $type,
            'billing' => [
                'name' => 'DESTINATARI SINTÈTIC',
                'nif' => '00000000T',
                'address' => 'Carrer fictici 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
            ],
            'lines' => [[
                'concept' => 'PROVA SINTÈTICA — cap servei real',
                'quantity' => '1.00',
                'unit_price' => $base,
                'base' => $base,
                'taxable_base' => $base,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => $base,
            ]],
            'totals' => [
                'taxable_base' => $base,
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_import' => '0.00',
                'total' => $base,
            ],
            'fiscal_snapshot' => ['issuer' => $frozenIssuer],
        ];
        if ($rectifying) {
            $record['TipoRectificativa'] = $isDifference ? 'I' : 'S';
            $record['FacturasRectificadas'] = [
                'IDFacturaRectificada' => [['NumSerieFactura' => 'TEST-ORIGINAL-000001']],
            ];
            if (!$isDifference) {
                $record['ImporteRectificacion'] = [
                    'BaseRectificada' => '120.00',
                    'CuotaRectificada' => '0.00',
                ];
            }
            $payload['rectification'] = [
                'mode' => $isDifference ? 'DIFERENCIES' : 'SUBSTITUCIO',
                'reason' => 'CORRECCIO_SINTETICA',
                'original_invoice_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'original_invoice_number' => 'TEST-ORIGINAL-000001',
                'invoices' => [[
                    'number' => 'TEST-ORIGINAL-000001',
                    'issue_date' => '01-10-2026',
                ]],
            ];
            if (!$isDifference) {
                $payload['rectification']['original_amounts'] = [
                    'taxable_base' => '120.00',
                    'iva_import' => '0.00',
                ];
            }
        }
        if (str_ends_with($variant, 'MULTI')) {
            $payload['lines'] = array_fill(0, 100, $payload['lines'][0]);
            foreach ($payload['lines'] as &$line) {
                foreach (['unit_price', 'base', 'taxable_base', 'total'] as $field) $line[$field] = '1.20';
            }
            unset($line);
        }
        $payload['aeat'] = ['record' => $record];
        if (!$qrEnabled) $payload['fiscal_qr_enabled'] = false;


        $pdf = $renderer->render(['invoice' => ['type' => $type, 'num_visible' => $number,
            'issued_at' => $when->format('Y-m-d H:i:s')], 'payload' => $payload], ['DOCUMENT_TYPE' => 'PDF'])['contents'];
        $key = $mode . '/' . $variant . ($qrEnabled ? '' : '-NO-QR') . '.pdf';
        $written = $writer->writeVerified($key, $pdf);
        $stored = $store->readVerified($key, $written['hash']);
        if ($stored !== $pdf || strlen($stored) !== $written['size']) {
            throw new RuntimeException('Custodied PDF size or bytes differ');
        }
        $url = $qrEnabled ? $urlBuilder->build($issuerNif, $number, $when, $base)['url'] : null;
        $optical = null;
        $rejected = null;
        if (!$renderOnly) {
        $optical = $qrEnabled ? $reader->verify($stored, $url, 35) : $reader->verifyWithoutFiscalQr($stored);
        if (($optical['ok'] ?? false) !== true || $optical['pdf_hash'] !== $written['hash']
            || ($qrEnabled && $optical['payload_hash'] !== hash('sha256', $url))
            || (!$qrEnabled && ($optical['qr_absence_verified'] ?? false) !== true)) {
            throw new RuntimeException('Optical evidence differs from stored PDF or frozen URL');
        }
        if (str_ends_with($variant, 'MULTI') && $optical['page_count'] < 2) {
            throw new RuntimeException('Multipage fixture did not produce multiple pages');
        }
        if ($qrEnabled) {
        // Guard against accidental reader bypass: wrong expected URL must fail.
        $rejected = false;
        try { $reader->verify($stored, $url . 'x', 35); }
        catch (\Prisma\Sif\Exception\SifException) { $rejected = true; }
        if (!$rejected) throw new RuntimeException('Reader accepted a different URL');
        }
        }
        $results[] = ['engine' => $mode, 'variant' => $variant, 'fiscal_qr_enabled' => $qrEnabled, 'ok' => true, 'expected_url' => $url,
            'url_utf8' => $qrEnabled ? preg_match('//u', $url) === 1 : null,
            'number_roundtrip_utf8' => $qrEnabled ? str_contains($url, rawurlencode($number)) : null,
            'storage_key' => $key, 'pdf_bytes' => strlen($stored),
            'generated_sha256' => hash('sha256', $pdf), 'stored_sha256' => $written['hash'],
            'reopened_sha256' => hash('sha256', $stored), 'wrong_url_rejected' => $rejected,
            'readback' => $optical];
        echo $mode . ' ' . $variant . ($qrEnabled ? ' QR' : ' NO-QR') . ($renderOnly ? " RENDER_AND_CUSTODY_PASS; OPTICAL_NOT_VERIFIED\n" : " PASS\n");
    } catch (Throwable $error) {
        $results[] = ['engine' => $mode, 'variant' => $variant, 'fiscal_qr_enabled' => $qrEnabled, 'ok' => false,
            'error' => get_class($error) . ': ' . $error->getMessage()];
        echo $mode . ' ' . $variant . ($qrEnabled ? ' QR' : ' NO-QR') . " FAIL: " . $error->getMessage() . "\n";
    }
    }
    }
}
file_put_contents($root . '/evidence.json', json_encode(['scope' => 'LOCAL_SYNTHETIC_REAL_SIF_RENDERER_PRIVATE_STORAGE',
    'optical_verification' => $renderOnly ? 'NOT_VERIFIED' : 'EXECUTED',
    'disabled_functions' => ini_get('disable_functions'),
    'php' => PHP_VERSION, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
exit(in_array(false, array_column($results, 'ok'), true) ? 1 : 0);
