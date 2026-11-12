<?php

declare(strict_types=1);

/**
 * UC004: centered A4 invoice identity regression. No DB, AEAT or writes.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
$layout = (string) file_get_contents(dirname(__DIR__)
    . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
require_once dirname(__DIR__) . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php';
$subject = new \Prisma\Sif\Service\PrismaBrandedTfpdfInvoiceLayout();
$offsetMethod = new ReflectionMethod($subject, 'headerVerticalOffset');
$failed = 0;
$passed = 0;
$check = static function (string $title, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $title . PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$check('Pill is text width plus 4.5mm on each side and centered in 72mm',
    str_contains($layout, '$headingTextWidth = $pdf->GetStringWidth($heading)')
    && str_contains($layout, '$pillWidth = $headingTextWidth + 9.0')
    && str_contains($layout, '$pillX = $identityX + ($identityWidth - $pillWidth) / 2')
    && str_contains($layout, 'heading exceeds centered badge width'));
$check('Pill, number and each date are centered independently',
    str_contains($layout, 'Cell($pillWidth, 6.8, $heading, 0, 0, \'C\')')
    && str_contains($layout, 'Cell($identityWidth, 8.4, $number, 0, 1, \'C\')')
    && str_contains($layout, 'Cell($identityWidth, 5.0, $date, 0, 1, \'C\')'));
$check('Number 18pt and dates 10.2pt are individually width guarded',
    str_contains($layout, '$numberSize = 19.2')
    && str_contains($layout, '$dateSize = 10.8')
    && str_contains($layout, 'GetStringWidth($number)')
    && str_contains($layout, 'GetStringWidth($date)')
    && str_contains($layout, 'date exceeds centered header column'));
$check('No operation date is invented: frozen list is rendered only',
    str_contains($layout, 'foreach ($dates as $date)')
    && !str_contains($layout, '2026/002922')
    && !str_contains($layout, 'date("Y-m-d")'));

foreach ([30.0, 35.0, 40.0] as $size) {
    $bottom = max($size + 24.0, 54.5);
    foreach ([1, 2, 3] as $dateCount) {
        $offset = $offsetMethod->invoke($subject, $bottom, $dateCount);
        $pillBottom = 11.6 + $offset + 10.6;
        $numberY = 24.3 + $offset;
        $numberBottom = $numberY + 8.4;
        $dateY = 34.1 + $offset;
        $dateBottom = $dateY + 5.0 * $dateCount + 0.4 * ($dateCount - 1);
        $qrFrameBottom = 13.6 + $size + 0.4 + 4.0 + 1.8;
        $qrLeft = 194.0 - $size - 2.0;
        $check('QR ' . $size . 'mm, ' . $dateCount . ' dates: content fits',
            $offset >= 0.0 && $offset <= 4.5
            && $pillBottom < $numberY
            && $numberBottom < $dateY
            && $dateBottom <= $bottom - 4.2 + 0.00001
            && $qrFrameBottom <= $bottom - 4.0
            && $qrLeft > 76.5 + 72.0);
    }
}
$check('Adaptive offset fits three frozen dates with any permitted QR',
    abs($offsetMethod->invoke($subject, 54.5, 1) - 4.5) < 0.001
    && abs($offsetMethod->invoke($subject, 54.5, 2) - 4.5) < 0.001
    && abs($offsetMethod->invoke($subject, 54.5, 3) - 0.4) < 0.001
    && abs($offsetMethod->invoke($subject, 59.0, 3) - 4.5) < 0.001
    && abs($offsetMethod->invoke($subject, 64.0, 3) - 4.5) < 0.001);
$check('Larger card fonts accompanied by dynamic card height',
    str_contains($layout, "SetFont('Roboto', 'B', 10.0)")
    && str_contains($layout, "SetFont('Roboto', 'B', 11.0)")
    && str_contains($layout, "SetFont('Roboto', '', 10.0)")
    && str_contains($layout, 'max(43.0, 19.4 + $rows * 5.9)')
    && str_contains($layout, 'MultiCell($width - 10.0, 5.9'));
$check('QR has symmetric top, caption and bottom padding',
    str_contains($layout, '$headerBottom = max($qrSize + 24.0, 54.5);')
    && str_contains($layout, '$frameY = 5.8;')
    && str_contains($layout, '$captionY = $frameY + 1.8;')
    && str_contains($layout, '$qrY = $captionY + 4.2 + 1.8;')
    && str_contains($layout, '$legendY = $qrY + $size + 0.4;')
    && str_contains($layout, '$frameHeight = $legendY + 4.0 + 1.8 - $frameY;'));
$check('Logo moves 3mm left with its original width and transparency',
    str_contains($layout, '$pdf->Image($logoPath, 14.0, $logoY, $width, $height')
    && str_contains($layout, '$width = min(52.0, 20.8 * $ratio)'));
$check('Fiscal VAT caption is IVA while immutable source remains unchanged',
    str_contains($layout, "'IVA (exempt'")
    && str_contains($layout, "str_starts_with($line, 'Quota IVA:')"));
$check('Footer renders two contiguous text runs without Cell padding',
    str_contains($layout, "$brandLabel = 'Associació PrisMa';")
    && str_contains($layout, '$labelWidth = $pdf->GetStringWidth($brandLabel);')
    && str_contains($layout, '$subtitleX = $brandX + $labelWidth + 0.8;')
    && str_contains($layout, '$pdf->Text($brandX, $footerBaseline, $brandLabel);')
    && str_contains($layout, '$pdf->Text($subtitleX, $footerBaseline, $subtitle);')
    && str_contains($layout, 'footer signature would overlap website')
    && !str_contains($layout, '$pdf->Cell($labelWidth + 1.2,'));
$check('QR uses opt-in blue and caption color on both sides',
    str_contains($layout, 'PrismaFiscalBlueQrPng::DIGITAL_INVOICE_RGB')
    && substr_count($layout, 'SetTextColor(140, 155, 179)') === 2);
$check('Footer has concise label and real multi-page alias',
    str_contains($layout, '$pdf->AliasNbPages();')
    && str_contains($layout, 'Associació PrisMa')
    && str_contains($layout, '— Formació psicopedagògica')
    && str_contains($layout, ' de {nb}')
    && !str_contains($layout, 'footerIssuerPostal'));
$check('Solid header has no rendered gradient or curved accent',
    str_contains($layout, '$pdf->SetFillColor(248, 250, 253)')
    && !str_contains($layout, '$pdf->fillCurvedHeaderAccent('));
$check('Logo and fiscal AEAT QR unchanged; no extra painted vertical bar',
    str_contains($layout, 'logo_prisma_sense_subtitol.png')
    && str_contains($layout, 'PrismaFiscalBlueQrPng::fromGrayscale')
    && !str_contains($layout, '$barHeight ='));
echo "UC004 centered header: {$passed} PASS, {$failed} FAIL (no DB)\n";
exit($failed === 0 ? 0 : 1);
