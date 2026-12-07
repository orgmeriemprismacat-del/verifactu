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
$check('FACTURA badge hugs the text instead of filling the centered column',
    str_contains($layout, '$identityX = 76.5;')
    && str_contains($layout, '$identityWidth = 72.0;')
    && str_contains($layout, '$pillHeight = 10.6;')
    && str_contains($layout, '$headingTextWidth = $pdf->GetStringWidth($heading);')
    && str_contains($layout, '$pillWidth = $headingTextWidth + 9.0;')
    && str_contains($layout, '$pillX = $identityX + ($identityWidth - $pillWidth) / 2;')
    && str_contains($layout, '$pdf->roundedRect($pillX, $pillY, $pillWidth')
    && str_contains($layout, 'heading exceeds centered badge width'));
$check('Lower fiscal identity adaptively without changing print content',
    str_contains($layout, '$verticalOffset = $this->headerVerticalOffset($headerBottom, count($dates));')
    && str_contains($layout, '$pillY = 11.6 + $verticalOffset;')
    && str_contains($layout, '$pdf->SetXY($identityX, 24.3 + $verticalOffset);')
    && str_contains($layout, 'headerVerticalOffset(float $headerBottom, int $dateCount)'));
$check('Invoice number and each date center independently and enlarge safely',
    str_contains($layout, '$numberSize = 19.2;')
    && str_contains($layout, 'Cell($identityWidth, 8.4, $number, 0, 1, \'C\')')
    && str_contains($layout, '$dateSize = 10.8;')
    && str_contains($layout, 'Cell($identityWidth, 5.0, $date, 0, 1, \'C\')')
    && str_contains($layout, '$dateY = max(34.1 + $verticalOffset,')
    && str_contains($layout, 'GetStringWidth($date)')
    && str_contains($layout, 'Fiscal invoice dates exceed available header height'));
$check('Owner logo stays at 52mm, uncropped and without a separate bar',
    str_contains($layout, '$width = min(52.0, 20.8 * $ratio)')
    && str_contains($layout, '$logoY = 18.0 + (24.8 - $height) / 2;')
    && str_contains($layout, '$pdf->Image($logoPath, 14.0, $logoY, $width, $height')
    && str_contains($layout, 'logo_prisma_sense_subtitol.png')
    && !str_contains($layout, '$pdf->Rect(14.0, $barY'));
$check('Uniform pale header shares one palette and a full-bleed divider',
    str_contains($layout, '$headerBottom = max($qrSize + 24.0, 54.5);')
    && str_contains($layout, '$pdf->Rect(0, 0, 210, $headerBottom,')
    && str_contains($layout, '$pdf->SetFillColor(248, 250, 253)')
    && !str_contains($layout, '$pdf->fillCurvedHeaderAccent(')
    && str_contains($layout, '$pdf->Line(0, $headerBottom, 210, $headerBottom)')
    && !str_contains($layout, '$pdf->Line(14, $headerBottom, 196, $headerBottom)')
    && str_contains($layout, '$top = $headerBottom + 8.0;'));
$check('QR frame scales across 30/35/40mm without crossing divider',
    str_contains($layout, '$qrSize = $this->qrSizeMm($html);')
    && str_contains($layout, '$qrY = $captionY + 4.2 + 1.8;')
    && str_contains($layout, '$legendY = $qrY + $size + 0.4;')
    && str_contains($layout, '$frameHeight = $legendY + 4.0 + 1.8 - $frameY;')
    && str_contains($layout, '$frameY + $frameHeight > $headerBottom - 4.0')
    && (13.6 + 30.0 + 0.4 + 4.0 + 1.8) < max(30.0 + 24.0, 54.5) - 4.0
    && (13.6 + 35.0 + 0.4 + 4.0 + 1.8) < max(35.0 + 24.0, 54.5) - 4.0
    && (13.6 + 40.0 + 0.4 + 4.0 + 1.8) < max(40.0 + 24.0, 54.5) - 4.0
    && str_contains($layout, '$size < 30.0 || $size > 40.0'));
$check('Fiscal QR has the correct real-print caption and retains VERI*FACTU',
    str_contains($layout, "'QR TRIBUTARI'")
    && str_contains($layout, "'VERI*FACTU'")
    && str_contains($layout, 'PrismaFiscalBlueQrPng::fromGrayscale'));
$check('Issuer and recipient names are bold; postal lines are muted blue',
    str_contains($layout, "if (\$i === 0)")
    && str_contains($layout, "SetFont('Roboto', 'B', 11.0)")
    && str_contains($layout, "SetFont('Roboto', '', 10.0)")
    && str_contains($layout, 'SetTextColor(...self::MUTED)'));
$check('Concept header and row both preserve 5mm left inset',
    str_contains($layout, 'SetX(19)')
    && str_contains($layout, 'SetXY(19.0, $y + 4.0)')
    && str_contains($layout, 'max(15.0,'));
$check('Blue table header has 2.5mm of top and bottom padding',
    str_contains($layout, '$headerHeight = 11.0;')
    && str_contains($layout, '$verticalPadding = 2.5;')
    && str_contains($layout, '$labelHeight = $headerHeight - 2 * $verticalPadding;')
    && str_contains($layout, '$pdf->SetY($y + $verticalPadding);')
    && str_contains($layout, '$pdf->SetY($y + $headerHeight);'));
$check('Quantity, price and amount columns align with the rows and preserve right padding',
    str_contains($layout, 'Cell(96, $labelHeight')
    && str_contains($layout, 'Cell(18, $labelHeight')
    && str_contains($layout, 'Cell(31, $labelHeight')
    && str_contains($layout, 'Cell(28, $labelHeight')
    && str_contains($layout, 'Cell(28, 5.3, $this->localeAmount((string) $row[3]'));
$check('Summary uses balanced 4–5mm interior margins without fiscal changes',
    str_contains($layout, '$summaryHeight = 36.0;')
    && str_contains($layout, '$y + 4.0')
    && str_contains($layout, '$y + 11.8')
    && str_contains($layout, '$y + 21.7')
    && str_contains($layout, '$y + 24.0')
    && str_contains($layout, '$y + $summaryHeight + 1.5'));
$check('Issuer/recipient cards use the same spacing for bold and secondary lines',
    str_contains($layout, 'max(43.0, 19.4 + $rows * 5.9)')
    && str_contains($layout, '$pdf->SetXY($x + 5.0, $y + 4.8)')
    && str_contains($layout, '$pdf->SetXY($x + 5.0, $y + 12.0)')
    && str_contains($layout, '$pdf->Ln(1.3)')
    && str_contains($layout, '$pdf->MultiCell($width - 10.0, 5.9'));
$check('VAT exemption note has matched horizontal and balanced vertical padding',
    str_contains($layout, '$lineHeight = 5.0;')
    && str_contains($layout, '$needed = 11.5 + $lines * $lineHeight + 4.9;')
    && str_contains($layout, '$pdf->SetXY($x + 5.0, $y + 4.0)')
    && str_contains($layout, '$pdf->SetXY($x + 5.0, $y + 11.5)')
    && str_contains($layout, '$this->ensureSpace($pdf, $needed + 3.0)'));
$check('No effect on fiscal issuance/AEAT/SMTP/worker source',
    !str_contains($layout, 'issueInvoice(')
    && !str_contains($layout, 'registerPayment(')
    && !str_contains($layout, '->send('));


$check('Fiscal issuer config cannot silently fall back in deployed environments',
    str_contains($sifConfig, "'name' => getenv('SIF_ISSUER_NAME') ?: (\$allowLocalFixtureFallback")
    && str_contains($sifConfig, "? 'Associació per al Desenvolupament Infantil i Familiar PrisMa' : '')")
    && !str_contains($sifConfig, "'name' => getenv('SIF_ISSUER_NAME') ?: 'Associacio PrisMa'"));
$check('Recipient city and province are printed as one line without rewriting frozen data',
    str_contains($renderer, '$postalCity .= ')
    && str_contains($renderer, '$province')
    && str_contains($renderer, '($province !== ')
    && str_contains($renderer, '$recipientPostalLines = implode')
    && str_contains($renderer, 'immutableRecipientIdentifier'));
$check('Frozen ALTA name still owns already-issued fiscal identity',
    str_contains($renderer, '$issuerFrozen = $payload')
    && str_contains($renderer, '$this->e($frozenIssuer'));

$check('Hybrid design never adds an external vertical logo bar',
    !str_contains($layout, '$barHeight')
    && !str_contains($layout, '$pdf->Rect(14.0, $barY')
    && str_contains($layout, '$pdf->Image($logoPath, 14.0, $logoY'));
$check('Type hierarchy is consistent between invoice, sections, totals and legal note',
    str_contains($layout, "SetFont('Roboto', 'B', 11.4)")
    && str_contains($layout, "SetFont('Roboto', 'B', 12.0)")
    && str_contains($layout, "SetFont('Roboto', '', 9.0)")
    && str_contains($layout, "SetFont('Roboto', '', 8.1)"));

$check('Larger course rows retain the 5mm concept inset and 4mm text top',
    str_contains($layout, '$height = max(15.0,')
    && str_contains($layout, '$pdf->SetXY(19.0, $y + 4.0)')
    && str_contains($layout, '$pdf->MultiCell(91.0, 5.3,'));
$check('Issuer and recipient use 4mm gutter with wider equal cards',
    str_contains($layout, '$this->card($pdf, 14.0, $top, 89.0')
    && str_contains($layout, '$this->card($pdf, 107.0, $top, 89.0')
    && str_contains($layout, '$this->cardHeight($pdf, $issuer, 89.0)'));
$check('A true IVA label retains frozen Quota IVA source field',
    str_contains($layout, "str_starts_with($line, 'Quota IVA:')")
    && str_contains($layout, "'IVA (exempt'")
    && str_contains($layout, ": 'IVA';"));
$check('Qr color and legends use requested digital palette only',
    str_contains($layout, 'PrismaFiscalBlueQrPng::DIGITAL_INVOICE_RGB')
    && substr_count($layout, 'SetTextColor(140, 155, 179)') === 2);
$check('Footer has directly adjacent brand and subtitle text runs',
    str_contains($layout, '$brandX = 14.0;')
    && str_contains($layout, '$footerBaseline = 286.5;')
    && str_contains($layout, '$labelWidth = $pdf->GetStringWidth($brandLabel);')
    && str_contains($layout, '$subtitleX = $brandX + $labelWidth + 0.8;')
    && str_contains($layout, '$pdf->Text($brandX, $footerBaseline, $brandLabel);')
    && str_contains($layout, '$pdf->Text($subtitleX, $footerBaseline, $subtitle);')
    && !str_contains($layout, '$pdf->Cell($labelWidth + 1.2,'));
$check('Footer is minimal and total pages are computed by tFPDF',
    str_contains($layout, '$pdf->AliasNbPages()')
    && str_contains($layout, '— Formació psicopedagògica')
    && str_contains($layout, ' de {nb}')
    && !str_contains($layout, 'footerIssuerPostal'));
$check('Clean original totals restored without an inner blue patch',
    !str_contains($layout, '$pdf->SetFillColor(233, 239, 249);')
    && !str_contains($layout, '$pdf->roundedRect($x + 2.0, $y + 23.0')
    && str_contains($layout, '$this->localeAmount($totalValue)'));

echo "UC004 approved layout: {$passes} PASS, {$failures} FAIL\n";
exit($failures === 0 ? 0 : 1);
