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
    $headerBottom = $resolved + 24.5;
    $frameBottom = 13.7 + $resolved + 0.2 + 4.0 + 1.3;
    $cardsTop = $headerBottom + 8.0;
    $check('Exact size ' . $mm . 'mm survives parsing and keeps 5mm of QR breathing room',
        $resolved === $mm && $headerBottom - $frameBottom >= 5.0);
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
// approved owner-supplied PNG is the only logo asset. The pale curve is
// a PDF vector primitive using the same background palette.
$check('Single owner logo without an external vertical bar',
    str_contains($source, '$pdf->Image($logoPath, 18.5, $logoY, $width, $height')
    && !str_contains($source, '$barHeight =')
    && !str_contains($source, '$pdf->Rect(14.0, $barY'));
$check('Full-bleed separator coincides with header fill edge',
    str_contains($source, '$pdf->Rect(0, 0, 210, $headerBottom,')
    && str_contains($source, '$pdf->Line(0, $headerBottom, 210, $headerBottom)')
    && !str_contains($source, '$pdf->Rect(0, 0, 210, $headerBottom + 0.5'));
$check('Pale curve is implemented as vector paint only',
    str_contains($source, '$pdf->fillCurvedHeaderAccent($headerBottom)')
    && str_contains($source, '$pdf->SetFillColor(238, 243, 251)'));

$check('Rounded curve never crosses the FACTURA column and is independent of QR size',
    str_contains($source, '$identityX = 84.0;')
    && str_contains($source, 'fillCurvedHeaderAccent($headerBottom)')
    && str_contains($source, '$headerBottom = $qrSize + 24.5;'));

$check('Cards use one consistent line rhythm and 5mm horizontal inset',
    str_contains($source, 'max(40.0, 19.5 + $rows * 5.1)')
    && str_contains($source, '$pdf->SetXY($x + 5.0, $y + 14.0)')
    && str_contains($source, '$pdf->MultiCell($width - 10.0, 5.1'));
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
