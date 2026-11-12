<?php

declare(strict_types=1);

// Pure offline smoke test for the SIF UC004 private asset report.
// No database, network, AEAT, file mutation or invoice issuance.
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
$root = dirname(__DIR__);
$preview = file_get_contents($root . '/scripts/comvive-uc004-fiscal-pdf-preview.php');
$layout = file_get_contents($root . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
if (!is_string($preview) || !is_string($layout)) exit(2);
$cases = [
    'v2 identifier distinguishes stale previews' =>
        str_contains($preview, 'UC004_FISCAL_PDF_PREVIEW_DEV_V2_LOGO'),
    'read only file provenance checks' =>
        str_contains($preview, 'logo_exists_at_expected_path')
        && str_contains($preview, 'logo_canonical_path_matches')
        && str_contains($preview, 'logo_png_mime')
        && str_contains($preview, 'logo_rgba'),
    'differentiate old underscore from hyphenated legacy file' =>
        str_contains($preview, 'original_logo_factura_exists')
        && str_contains($preview, 'misnamed_logo_factura_hyphen_exists'),
    'logo SHA checks the user supplied artifact' =>
        str_contains($preview, 'd439346a8f6b8b75e296dce9be90e0bc03ab91af007e33bdc2d12ff4705e3ea2'),
    'brand blocking has its own status' =>
        str_contains($preview, 'PREVIEW_BRAND_ASSETS_NOT_READY'),
    'renderer still requires PNG RGBA' =>
        str_contains($layout, 'logo_prisma_sense_subtitol.png')
        && str_contains($layout, 'ord($pngHeader[25]) !== 6'),
    'fiscal safety constraints remain' =>
        str_contains($preview, "SELECT UUID_FACTURA, ESTAT_FACTURA, ESTAT_AEAT")
        && str_contains($preview, 'InvoiceDocumentSnapshotRepository')
        && !str_contains($preview, 'issueInvoice(')
        && !str_contains($preview, '->registerDocument('),
];
$failed = 0;
foreach ($cases as $label => $pass) {
    echo ($pass ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed += (int) !$pass;
}
exit($failed === 0 ? 0 : 1);
