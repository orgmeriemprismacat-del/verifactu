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
    str_contains($layout, '$numberSize = 18.0')
    && str_contains($layout, '$dateSize = 10.2')
    && str_contains($layout, 'GetStringWidth($number)')
    && str_contains($layout, 'GetStringWidth($date)')
    && str_contains($layout, 'date exceeds centered header column'));
$check('No operation date is invented: frozen list is rendered only',
    str_contains($layout, 'foreach ($dates as $date)')
    && !str_contains($layout, '2026/002922')
    && !str_contains($layout, 'date("Y-m-d")'));

foreach ([30.0, 35.0, 40.0] as $size) {
    $bottom = max($size + 21.5, 54.1);
    foreach ([1, 2, 3] as $dateCount) {
        $offset = $offsetMethod->invoke($subject, $bottom, $dateCount);
        $pillBottom = 11.6 + $offset + 10.6;
        $numberY = 24.3 + $offset;
        $numberBottom = $numberY + 8.4;
        $dateY = 34.1 + $offset;
        $dateBottom = $dateY + 5.0 * $dateCount + 0.4 * ($dateCount - 1);
        $qrFrameBottom = 11.5 + $size + 0.2 + 4.0 + 1.3;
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
$check('Adaptive offset preserves three dates beside QR 30/35/40',
    abs($offsetMethod->invoke($subject, 54.1, 1) - 4.5) < 0.001
    && abs($offsetMethod->invoke($subject, 54.1, 2) - 4.5) < 0.001
    && abs($offsetMethod->invoke($subject, 54.1, 3) - 0.0) < 0.001
    && abs($offsetMethod->invoke($subject, 56.5, 3) - 2.4) < 0.001
    && abs($offsetMethod->invoke($subject, 61.5, 3) - 4.5) < 0.001);
$check('Larger card fonts accompanied by dynamic card height',
    str_contains($layout, "SetFont('Roboto', 'B', 9.6)")
    && str_contains($layout, "SetFont('Roboto', 'B', 10.6)")
    && str_contains($layout, "SetFont('Roboto', '', 9.5)")
    && str_contains($layout, 'max(42.0, 19.4 + $rows * 5.6)')
    && str_contains($layout, 'MultiCell($width - 10.0, 5.6'));
$check('QR close to upper edge with adequate card bottom space',
    str_contains($layout, '$headerBottom = max($qrSize + 21.5, 54.1);')
    && str_contains($layout, '$qrY = 11.5;')
    && str_contains($layout, '$frameY = 4.8;')
    && str_contains($layout, '$pdf->SetXY($x, 5.3);'));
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
