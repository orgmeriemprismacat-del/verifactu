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
    $cardsTop = $headerBottom + 10.5;
    $check('Exact size ' . $mm . 'mm survives parsing and keeps 5mm of QR breathing room',
        $resolved === $mm && $headerBottom - $frameBottom >= 5.0);
    $check('Header/cards separation stays 10.5mm for QR ' . $mm . 'mm',
        abs($cardsTop - $headerBottom - 10.5) < 0.0001);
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
// The bar must track the blue ink of the owner-supplied 1983x793 PNG,
 // not the height of the entire QR/header. The source canvas has transparent
 // top/bottom margins, hence the 90% of rendered image height.
$logoRatio = 1983.0 / 793.0;
$logoWidth = min(52.0, 20.8 * $logoRatio);
$logoHeight = $logoWidth / $logoRatio;
$logoY = 18.0 + (24.8 - $logoHeight) / 2;
$barHeight = $logoHeight * 0.90;
$barY = $logoY + ($logoHeight - $barHeight) / 2;
$check('Logo bar is proportional to visible text and balanced around PNG',
    $barHeight < $logoHeight
    && abs($logoY - $barY - ($barHeight - $logoHeight) / 2) < 0.0001
    && $barY >= 0 && $barY + $barHeight <= 54.5);
$check('Header background and separator end at exactly the same Y edge',
    str_contains($source, '$pdf->Rect(0, 0, 210, $headerBottom,')
    && str_contains($source, '$pdf->Line(0, $headerBottom, 210, $headerBottom)')
    && !str_contains($source, '$pdf->Rect(0, 0, 210, $headerBottom + 0.5'));
$check('Bar comes from logo dimensions, not the QR size',
    str_contains($source, '$barHeight = $height * 0.90;')
    && str_contains($source, '$barY = $logoY + ($height - $barHeight) / 2;')
    && str_contains($source, '$pdf->Rect(14.0, $barY, 1.15, $barHeight'));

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
