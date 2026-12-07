<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PhpQrCodePngEncoder;
use Prisma\Sif\Service\PrismaFiscalBlueQrPng as Blue;
use Prisma\Sif\Exception\SifException;

$encoder = new PhpQrCodePngEncoder(
    dirname(__DIR__) . '/vendor/phpqrcode/phpqrcode.php'
);
$url = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR?nif=G00000000'
    . '&numserie=TEST-QR-BLAU-001&fecha=11-11-2026&importe=180.00';
$original = $encoder->encode($url, 'M');
$blue = Blue::fromGrayscale($original); // Legacy high-contrast default
$digital = Blue::fromGrayscale($original, Blue::DIGITAL_INVOICE_RGB);
$ihdr = static fn(string $png): array => [
    unpack('N', substr($png, 16, 4))[1],
    unpack('N', substr($png, 20, 4))[1],
    ord($png[25]),
];
$before = $ihdr($original);
$after = $ihdr($blue);
$afterDigital = $ihdr($digital);
$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if ($ok) ++$pass; else ++$fail;
};
$check('Colorized QR keeps width and height, changes grayscale to RGB',
    $before[0] === $after[0] && $before[1] === $after[1]
    && $before[2] === 0 && $after[2] === 2);

$readRgb = static function (string $png): string {
    $at = 8;
    $idat = '';
    while ($at + 12 <= strlen($png)) {
        $size = unpack('N', substr($png, $at, 4))[1];
        $type = substr($png, $at + 4, 4);
        if ($type === 'IDAT') $idat .= substr($png, $at + 8, $size);
        $at += 12 + $size;
        if ($type === 'IEND') break;
    }
    return (string) gzuncompress($idat);
};
$grayBytes = $readRgb($original);
$rgbBytes = $readRgb($blue);
$rgbDigital = $readRgb($digital);
$width = $before[0];
$firstRow = substr($rgbBytes, 1, $width * 3);
$check('Original four-module quiet zone stays pure white',
    substr($firstRow, 0, 24) === str_repeat("\xFF", 24));
$black = 0;
$white = 0;
$pixelParity = true;
$digitalParity = $afterDigital === $after
    && strlen($rgbDigital) === strlen($rgbBytes);
for ($y = 0; $y < $width; $y++) {
    $gOffset = $y * ($width + 1);
    $cOffset = $y * ($width * 3 + 1);
    if ($grayBytes[$gOffset] !== "\x00" || $rgbBytes[$cOffset] !== "\x00") {
        $pixelParity = false;
        break;
    }
    for ($x = 0; $x < $width; $x++) {
        $mono = $grayBytes[$gOffset + $x + 1];
        $color = substr($rgbBytes, $cOffset + 1 + $x * 3, 3);
        if ($mono === "\x00") {
            ++$black;
            if ($color !== "\x22\x48\x8C") $pixelParity = false;
            if (substr($rgbDigital, $cOffset + 1 + $x * 3, 3)
                !== "\x7B\x8F\xB6") $digitalParity = false;
        } elseif ($mono === "\xFF") {
            ++$white;
            if ($color !== "\xFF\xFF\xFF") $pixelParity = false;
            if (substr($rgbDigital, $cOffset + 1 + $x * 3, 3)
                !== "\xFF\xFF\xFF") $digitalParity = false;
        } else {
            $pixelParity = false;
        }
    }
}
$check('Original QR palette stays #22488C for other callers',
    $pixelParity && $black > 0 && $white > 0);
$check('Digital #7B8FB6 keeps identical modules, dimensions and quiet zone',
    $digitalParity && $black > 0 && $white > 0
    && substr($rgbDigital, 1, 24) === str_repeat("\xFF", 24));
try {
    Blue::fromGrayscale($original, "\xFF\xFF\xFF");
    $check('Invalid white-on-white palette rejected', false);
} catch (SifException) {
    $check('Invalid white-on-white palette rejected', true);
}
$corrupt = substr_replace($original, "\xAA", 30, 1);
try {
    Blue::fromGrayscale($corrupt);
    $check('Corrupted PNG CRC rejected', false);
} catch (SifException) {
    $check('Corrupted PNG CRC rejected', true);
}
$manifest = json_decode((string) file_get_contents(
    dirname(__DIR__) . '/config/pay-domain-deployment.json'
), true, 512, JSON_THROW_ON_ERROR);
$needed = ['src/Service/PrismaFiscalBlueQrPng.php',
    'src/Service/PrismaTfpdfCanvas.php'];
$check('Both print helpers in PAY manifest exactly once',
    array_reduce($needed, static fn(bool $ok, string $file): bool =>
        $ok && count(array_filter(
            $manifest['sifFiles'] ?? [], static fn($name): bool => $name === $file
        )) === 1, true));

echo "UC004 blue QR: {$pass} PASS, {$fail} FAIL (no network/DB)\n";
exit($fail === 0 ? 0 : 1);
