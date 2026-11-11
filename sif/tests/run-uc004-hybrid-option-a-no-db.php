<?php

declare(strict_types=1);

/**
 * UC004 hybrid A-style layout contract. No MySQL, SMTP, AEAT, actual fiscal
 * document publication, or private file mutation.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
$root = dirname(__DIR__);
$layout = (string) file_get_contents($root . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
$canvas = (string) file_get_contents($root . '/src/Service/PrismaTfpdfCanvas.php');
$renderer = (string) file_get_contents($root . '/src/Service/VerifactuFiscalPdfRenderer.php');
$manifest = json_decode((string) file_get_contents(
    $root . '/config/pay-domain-deployment.json'
), true, 512, JSON_THROW_ON_ERROR);
$passed = 0;
$failed = 0;
$check = static function (string $title, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $title . PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$check('Curved wash uses a supported cubic PDF path with restricted A4 bounds',
    str_contains($canvas, 'public function fillCurvedHeaderAccent(float $headerBottom)')
    && str_contains($canvas, 'is_finite($headerBottom)')
    && str_contains($canvas, "'c'")
    && str_contains($canvas, "'h f'")
    && str_contains($canvas, '$this->_out('));
$check('Header curve now has visible corporate contrast, not near-white on near-white',
    str_contains($layout, 'SetFillColor(248, 250, 253)')
    && str_contains($layout, 'SetFillColor(232, 239, 250)')
    && !str_contains($layout, 'SetFillColor(243, 247, 253)')
    && str_contains($layout, 'fillCurvedHeaderAccent($headerBottom)'));
$check('No added bar, only approved owner transparent PNG',
    str_contains($layout, 'logo_prisma_sense_subtitol.png')
    && str_contains($layout, '$width = min(52.0, 20.8 * $ratio)')
    && str_contains($layout, 'Image($logoPath, 18.5, $logoY')
    && !str_contains($layout, '$barHeight =')
    && !str_contains($layout, 'Rect(14.0, $barY'));
$check('FACTURA badge size is measured from actual text and centered in the header',
    str_contains($layout, '$headingTextWidth = $pdf->GetStringWidth($heading);')
    && str_contains($layout, '$pillWidth = $headingTextWidth + 8.0;')
    && str_contains($layout, '$pillX = $identityX + ($identityWidth - $pillWidth) / 2;')
    && str_contains($layout, '$headingSize = $type ===')
    && str_contains($layout, 'roundedRect($pillX, $pillY')
    && str_contains($layout, 'Fiscal invoice heading exceeds centered badge width'));
$check('Centered header prints immutable title, number and date list without samples',
    str_contains($layout, 'Cell($pillWidth, 6.0, $heading, 0, 0, \'C\')')
    && str_contains($layout, 'Cell($identityWidth, 7.2, $number, 0, 1, \'C\')')
    && str_contains($layout, 'Cell($identityWidth, 4.8, $date, 0, 1, \'C\')')
    && str_contains($layout, 'foreach ($dates as $date)')
    && !str_contains($layout, '2026/002922'));
$check('QR size, blue image and full bleed divider remain unchanged',
    str_contains($layout, '$headerBottom = $qrSize + 24.5;')
    && str_contains($layout, '$pdf->Line(0, $headerBottom, 210, $headerBottom)')
    && str_contains($layout, 'PrismaFiscalBlueQrPng::fromGrayscale($png)')
    && str_contains($layout, '$size < 30.0 || $size > 40.0'));
$check('Cards are only moved 2.5 mm upward without changing personal data',
    str_contains($layout, '$top = $headerBottom + 8.0;')
    && str_contains($layout, "EMISSOR', \$issuer")
    && str_contains($layout, "DESTINATARI', \$recipient"));
$check('Existing clean totals card is restored without colored inner badge',
    !str_contains($layout, 'SetFillColor(233, 239, 249)')
    && !str_contains($layout, 'roundedRect($x + 2.0, $y + 23.0')
    && str_contains($layout, '$this->localeAmount($totalValue)')
    && str_contains($layout, "Cell(48, 7, 'TOTAL FACTURA'"));
$check('Invoice number is 15.4pt by default, shrinks for long series without clipping',
    str_contains($layout, '$numberSize = 15.4;')
    && str_contains($layout, '$numberSize = max(9.0, $numberSize - 0.4);')
    && str_contains($layout, 'Fiscal invoice number exceeds centered header column'));
$check('Dates default to 9.4pt and fit independently without fabricating operation dates',
    str_contains($layout, '$dateSize = 9.4;')
    && str_contains($layout, '$dateSize = max(7.5, $dateSize - 0.3);')
    && str_contains($layout, 'SetTextColor(82, 100, 133)')
    && str_contains($layout, 'foreach ($dates as $date)'));

$check('VAT E1 legal notice and fiscal values are unchanged',
    str_contains($layout, "'EXEMPCIÓ D’IVA'")
    && str_contains($layout, 'MultiCell(172, $lineHeight, $notice')
    && str_contains($renderer, 'PrismaInvoiceExemptionLegalNotice::fromFrozenPayload($payload)'));
$check('Updated canvas and layout deployed exactly once in PAY manifest',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn($p): bool => $p === 'src/Service/PrismaTfpdfCanvas.php')) === 1
    && count(array_filter($manifest['sifFiles'] ?? [],
        static fn($p): bool => $p === 'src/Service/PrismaBrandedTfpdfInvoiceLayout.php')) === 1);
echo "UC004 hybrid print: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
