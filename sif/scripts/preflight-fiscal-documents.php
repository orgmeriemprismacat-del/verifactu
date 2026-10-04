<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\VerifactuQrUrlBuilder;
use Prisma\Sif\Service\{
    CommandPdfRenderer,
    FiscalInvoiceHtmlBuilder,
    PrivateDocumentStore,
    QrCodeDecoderVerifier,
    QrCodeRenderer
};

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Fiscal document preflight requires CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$documents = $config['documents'] ?? [];
$checks = [];
$details = [];

$checks['proc_open_available'] = function_exists('proc_open');
$checks['document_root_configured'] = trim((string) ($documents['root'] ?? '')) !== '';
$checks['issuer_nif_configured'] = preg_match(
    '/^[A-Z0-9]{9}$/D',
    strtoupper(trim((string) (($config['issuer']['nif'] ?? '') ?: getenv('SIF_ISSUER_NIF') ?: '')))
) === 1;

try {
    new PrivateDocumentStore(
        (string) ($documents['root'] ?? ''),
        (int) ($documents['max_bytes'] ?? 20971520)
    );
    $checks['private_storage_ready'] = true;
} catch (Throwable $error) {
    $checks['private_storage_ready'] = false;
    $details['private_storage'] = $error->getMessage();
}

$environment = (string) ($config['env'] ?? getenv('SIF_ENV') ?: 'DEVELOPMENT');
$issuerNif = strtoupper(trim((string) (($config['issuer']['nif'] ?? '') ?: getenv('SIF_ISSUER_NIF') ?: '')));

try {
    $url = (new VerifactuQrUrlBuilder())->build(
        $environment,
        $issuerNif,
        'A2026/000001&TEST',
        '04-10-2026',
        '120.00'
    );
    $qr = (new QrCodeRenderer((string) ($documents['qrencode_bin'] ?? 'qrencode')))->renderPng($url);
    (new QrCodeDecoderVerifier((string) ($documents['zbarimg_bin'] ?? 'zbarimg')))
        ->assertDecodesTo($qr, $url);
    $checks['qr_level_m_roundtrip'] = true;

    $syntheticInvoice = [
        'NUM_VISIBLE' => 'A2026/000001',
        'DATA_EMISSIO' => '2026-10-04 12:00:00',
        'BILLING_NOM_RAO' => 'RECEPTOR PROVA',
        'BILLING_NIF_CIF' => '12345678Z',
        'BILLING_PAIS' => 'ES',
        'BASE_IMPOSABLE' => '120.00',
        'IVA_IMPORT' => '0.00',
        'TOTAL' => '120.00',
    ];
    $syntheticLines = [[
        'CONCEPTE' => 'Document fiscal de prova',
        'QUANTITAT' => '1.00',
        'PREU_UNITARI' => '120.00',
        'TOTAL' => '120.00',
    ]];
    $html = (new FiscalInvoiceHtmlBuilder(
        (string) ($config['issuer']['name'] ?? ''),
        (string) ($config['issuer']['nif'] ?? '')
    ))->build($syntheticInvoice, $syntheticLines, $qr);
    $checks['pdf_contains_required_qr_labels'] =
        str_contains($html, 'QR tributario:')
        && str_contains($html, 'VERI*FACTU')
        && str_contains($html, 'width:35mm;height:35mm');

    $pdf = (new CommandPdfRenderer((string) ($documents['wkhtmltopdf_bin'] ?? 'wkhtmltopdf')))
        ->render($html);
    $checks['pdf_renderer_roundtrip'] = str_starts_with($pdf, '%PDF-');
} catch (Throwable $error) {
    $checks['qr_level_m_roundtrip'] ??= false;
    $checks['pdf_contains_required_qr_labels'] ??= false;
    $checks['pdf_renderer_roundtrip'] ??= false;
    $details['renderer'] = $error->getMessage();
}

$ok = !in_array(false, $checks, true);
echo json_encode([
    'ok' => $ok,
    'environment' => $environment,
    'checks' => $checks,
    'details' => $details,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;

exit($ok ? 0 : 1);
