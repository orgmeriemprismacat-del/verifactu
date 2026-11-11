<?php

declare(strict_types=1);

/**
 * UC004: print-native fidelity regression for approved PrisMa invoice.
 * No DB, AEAT, SMTP, Redsys, or fiscal document publication.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);

$root = dirname(__DIR__);
$failures = 0;
$passes = 0;
$check = static function (string $title, bool $condition) use (&$failures, &$passes): void {
    echo ($condition ? 'PASS ' : 'FAIL ') . $title . PHP_EOL;
    if ($condition) ++$passes; else ++$failures;
};
$read = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);
$layout = $read('src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
$renderer = $read('src/Service/VerifactuFiscalPdfRenderer.php');
$sifConfig = $read('config/sif.php');
$preview = $read('scripts/comvive-uc004-fiscal-pdf-preview.php');
$manifest = json_decode($read('config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR);
$newLogo = $root . '/resources/branding/logo_prisma_sense_subtitol.png';
$oldLogo = $root . '/resources/branding/logo_factura.png';

// The final logo is supplied by the PrisMa owner via private PAY-DEV FTP.
// The rejected assistant-prepared image must not be bundled or overwritten
// during future manifest deployments. On servers with the approved file,
// validate PNG transparency, size and the exact owner-uploaded SHA256.
$newInfo = is_file($newLogo) ? @getimagesize($newLogo) : false;
$newBytes = is_file($newLogo) ? @file_get_contents($newLogo) : false;
$check('Owner-supplied logo is PNG RGBA with expected content when installed',
    !is_file($newLogo) || (
        is_array($newInfo) && ($newInfo['mime'] ?? null) === 'image/png'
        && (int) ($newInfo[0] ?? 0) === 1983
        && (int) ($newInfo[1] ?? 0) === 793
        && is_string($newBytes) && strlen($newBytes) === 671697
        && ord($newBytes[25]) === 6
        && hash('sha256', $newBytes) === 'd439346a8f6b8b75e296dce9be90e0bc03ab91af007e33bdc2d12ff4705e3ea2'
    ));
$check('Bundled original invoice logo stays separate',
    is_file($oldLogo) && $oldLogo !== $newLogo
    && str_contains($layout, 'logo_prisma_sense_subtitol.png'));
$check('Rejected generated asset excluded from PAY deployment manifest',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($name): bool =>
            $name === 'resources/branding/logo_prisma_sense_subtitol.png')) === 0);
$check('Private preview checks the new branded logo asset',
    str_contains($preview, "resources/branding/logo_prisma_sense_subtitol.png"));
$check('Header has the exact mockup hierarchy and balanced three-column placement',
    str_contains($layout, '$identityX = 89.0')
    && str_contains($layout, '$identityWidth = 62.0')
    && str_contains($layout, "SetFont('Roboto', 'B', 11.2)")
    && str_contains($layout, '$dateY = max(33.2,')
    && str_contains($layout, '$headingSize = $type')
    && str_contains($layout, 'GetStringWidth($heading)'));
$check('Approved owner logo is larger but never distorted',
    str_contains($layout, '$width = min(62.0, 24.8 * $ratio)')
    && str_contains($layout, "18.0, 18.0, \$width, \$height, 'PNG'")
    && str_contains($layout, 'logo_prisma_sense_subtitol.png'));
$check('Header uses a slim, long accent and preserves the original 60.5mm divider',
    str_contains($layout, '$pdf->Rect(14, 11.5, 1.15, 38.0')
    && str_contains($layout, '$pdf->Line(14, 60.5, 196, 60.5)'));
$check('QR frame size follows actual fiscal QR width and stays within the header',
    str_contains($layout, '$qrY = 13.7;')
    && str_contains($layout, '$legendY = $qrY + $size + 0.2;')
    && str_contains($layout, '$frameHeight = $legendY + 4.0 + 1.3 - $frameY;')
    && str_contains($layout, '$frameY + $frameHeight > 60.0')
    && (13.7 + 40.0 + 0.2 + 4.0 + 1.3) < 60.0
    && str_contains($layout, '$size < 30.0 || $size > 40.0'));
$check('Fiscal QR has the correct real-print caption and retains VERI*FACTU',
    str_contains($layout, "'QR TRIBUTARI'")
    && str_contains($layout, "'VERI*FACTU'")
    && str_contains($layout, 'PrismaFiscalBlueQrPng::fromGrayscale'));
$check('Issuer and recipient names are bold; postal lines are muted blue',
    str_contains($layout, "if (\$i === 0)")
    && str_contains($layout, "SetFont('Roboto', 'B', 8.9)")
    && str_contains($layout, 'SetTextColor(...self::MUTED)'));
$check('Concept header and row both have 5mm left inset',
    str_contains($layout, 'SetX(19)')
    && str_contains($layout, 'SetXY(19.0, $y + 4.0)')
    && str_contains($layout, 'max(15.0,'));
$check('Summary has reduced vertical padding without changing fiscal inputs',
    str_contains($layout, '84, 34.5')
    && str_contains($layout, '$y + 2.6')
    && str_contains($layout, '$y + 9.7')
    && str_contains($layout, '$y + 36.4'));
$check('No effect on fiscal issuance/AEAT/SMTP/worker source',
    !str_contains($layout, 'issueInvoice(')
    && !str_contains($layout, 'registerPayment(')
    && !str_contains($layout, '->send('));


$check('Configured default issuer uses the full legal name for future invoices',
    str_contains($sifConfig,
        "'name' => getenv('SIF_ISSUER_NAME') ?: 'Associació per al Desenvolupament Infantil i Familiar PrisMa'")
    && !str_contains($sifConfig,
        "'name' => getenv('SIF_ISSUER_NAME') ?: 'Associacio PrisMa'"));
$check('Recipient city and province are printed as one line without rewriting frozen data',
    str_contains($renderer, "$postalCity .= ' (' . $province . ')';")
    && str_contains($renderer, "($province !== '' && $city === '') ? $province : ''")
    && str_contains($renderer, "$recipientPostalLines = implode('<br>'")
    && str_contains($renderer, "$recipientIdentifier = $this->immutableRecipientIdentifier"));
$check('Frozen ALTA name still owns already-issued fiscal identity',
    str_contains($renderer, "$issuerFrozen = $payload['fiscal_snapshot']['issuer']")
    && str_contains($renderer, "$this->e($frozenIssuer['name'])"));

echo "UC004 approved layout: {$passes} PASS, {$failures} FAIL\n";
exit($failures === 0 ? 0 : 1);
