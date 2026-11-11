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
$preview = $read('scripts/comvive-uc004-fiscal-pdf-preview.php');
$manifest = json_decode($read('config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR);
$newLogo = $root . '/resources/branding/logo_prisma_sense_subtitol.png';
$oldLogo = $root . '/resources/branding/logo_factura.png';

$newInfo = is_file($newLogo) ? @getimagesize($newLogo) : false;
$oldInfo = is_file($oldLogo) ? @getimagesize($oldLogo) : false;
$newBytes = is_file($newLogo) ? file_get_contents($newLogo) : false;
$check('A separate alpha PNG keeps the original PrisMa wordmark but excludes its subtitle',
    is_array($newInfo) && is_array($oldInfo)
    && ($newInfo['mime'] ?? null) === 'image/png'
    && ($newInfo[0] ?? 0) >= 200
    && ($newInfo[1] ?? 999) < ($oldInfo[1] ?? 0)
    && is_string($newBytes) && strlen($newBytes) > 500
    && ord($newBytes[25]) === 6);
$check('Original invoice logo remains in its previous location',
    is_file($oldLogo) && $oldLogo !== $newLogo
    && str_contains($layout, 'logo_prisma_sense_subtitol.png'));
$check('PAY manifest deploys the new PNG just once',
    count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($name): bool =>
            $name === 'resources/branding/logo_prisma_sense_subtitol.png')) === 1);
$check('Private preview checks the new branded logo asset',
    str_contains($preview, "resources/branding/logo_prisma_sense_subtitol.png"));
$check('Header uses the approved hierarchy: blue invoice word, smaller number, lighter dates',
    str_contains($layout, "strlen(\$heading) > 22 ? 8.4 : 10.7")
    && str_contains($layout, "SetFont('Roboto', 'B', 10.8)")
    && str_contains($layout, '$dateY = 28.7'));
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

echo "UC004 approved layout: {$passes} PASS, {$failures} FAIL\n";
exit($failures === 0 ? 0 : 1);
