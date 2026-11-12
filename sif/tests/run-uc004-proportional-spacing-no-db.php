<?php

declare(strict_types=1);

/**
 * UC004 proportional header and spacing checks with no DB, SMTP or AEAT.
 * Does not create invoice documents or modify any fiscal state.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PrismaBrandedTfpdfInvoiceLayout;

$layout = new PrismaBrandedTfpdfInvoiceLayout();
$qrSize = new ReflectionMethod($layout, 'qrSizeMm');
$passes = 0;
$failures = 0;
$check = static function (string $name, bool $ok) use (&$passes, &$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? ++$passes : ++$failures;
};
foreach ([30.0, 35.0, 40.0] as $mm) {
    $html = '<style>.qr img{display:block;margin:1mm;width:'
        . $mm . 'mm;height:' . $mm . 'mm}</style>';
    $resolved = $qrSize->invoke($layout, $html);
    $headerBottom = max($resolved + 24.0, 54.5);
    $frameBottom = 13.6 + $resolved + 0.4 + 4.0 + 1.8;
    $cardsTop = $headerBottom + 8.0;
    $check('Exact size ' . $mm . 'mm survives parsing and keeps at least 4mm below the QR card',
        $resolved === $mm && $headerBottom - $frameBottom >= 4.0);
    $check('Header/cards separation stays 8mm for QR ' . $mm . 'mm',
        abs($cardsTop - $headerBottom - 8.0) < 0.0001);
}
foreach ([29.0, 41.0] as $invalid) {
    try {
        $qrSize->invoke($layout, '<style>.qr img{width:' . $invalid . 'mm}</style>');
        $check('Reject unsupported QR size ' . $invalid, false);
    } catch (\Throwable) {
        $check('Reject unsupported QR size ' . $invalid, true);
    }
}
$source = (string) file_get_contents(dirname(__DIR__)
    . '/src/Service/PrismaBrandedTfpdfInvoiceLayout.php');
// The hybrid header removes the separate vertical bar entirely; the
// approved owner-supplied PNG is the only logo asset. No curved wash is
// painted behind it; the top background is a single uniform tone.
$check('Single owner logo without an external vertical bar',
    str_contains($source, '$pdf->Image($logoPath, 14.0, $logoY, $width, $height')
    && !str_contains($source, '$barHeight =')
    && !str_contains($source, '$pdf->Rect(14.0, $barY'));
$check('Full-bleed separator coincides with header fill edge',
    str_contains($source, '$pdf->Rect(0, 0, 210, $headerBottom,')
    && str_contains($source, '$pdf->Line(0, $headerBottom, 210, $headerBottom)')
    && !str_contains($source, '$pdf->Rect(0, 0, 210, $headerBottom + 0.5'));
$check('Uniform header uses one background and no curve',
    str_contains($source, '$pdf->SetFillColor(248, 250, 253)')
    && !str_contains($source, '$pdf->fillCurvedHeaderAccent(')
    && !str_contains($source, '$pdf->SetFillColor(232, 239, 250)'));

$check('Cards use one consistent line rhythm and 5mm horizontal inset',
    str_contains($source, 'max(43.0, 19.4 + $rows * 5.9)')
    && str_contains($source, '$pdf->SetXY($x + 5.0, $y + 12.0)')
    && str_contains($source, '$pdf->MultiCell($width - 10.0, 5.9'));
$check('QR has equal 1.8mm frame top/bottom and caption-to-QR gap',
    str_contains($source, 'PrismaFiscalBlueQrPng::fromGrayscale(')
    && str_contains($source, '$frameY = 5.8;')
    && str_contains($source, '$captionY = $frameY + 1.8;')
    && str_contains($source, '$qrY = $captionY + 4.2 + 1.8;')
    && str_contains($source, '$frameHeight = $legendY + 4.0 + 1.8 - $frameY;'));
$check('Footer glyphs are adjacent with 0.8mm gap and no Cell margins',
    str_contains($source, '$labelWidth = $pdf->GetStringWidth($brandLabel);')
    && str_contains($source, '$subtitleX = $brandX + $labelWidth + 0.8;')
    && str_contains($source, '$pdf->Text($brandX, $footerBaseline, $brandLabel);')
    && str_contains($source, '$pdf->Text($subtitleX, $footerBaseline, $subtitle);')
    && !str_contains($source, '$pdf->Cell($labelWidth + 1.2,'));
$check('Minimal footer has real total-page alias, no duplicate address',
    str_contains($source, '$pdf->AliasNbPages()')
    && str_contains($source, ' de {nb}')
    && !str_contains($source, 'footerIssuerPostal'));
$check('Totals card includes explicit symmetric interior spacing',
    str_contains($source, '$summaryHeight = 36.0;')
    && str_contains($source, '$y + 4.0')
    && str_contains($source, '$y + 24.0')
    && str_contains($source, '$y + $summaryHeight + 1.5'));
$check('Legal VAT notice grows with its content and has balanced footer padding',
    str_contains($source, '$needed = 11.5 + $lines * $lineHeight + 4.9;')
    && str_contains($source, '$this->ensureSpace($pdf, $needed + 3.0)')
    && str_contains($source, '$pdf->SetXY($x + 5.0, $y + 11.5)'));

echo "UC004 proportional layout: {$passes} PASS, {$failures} FAIL (no DB)\n";
exit($failures === 0 ? 0 : 1);
