<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Recolor ONLY the already encoded black/white fiscal QR for print.
 * Never regenerate the QR matrix or alter the immutable AEAT URL.
 *
 * Supports the bundled pure-PHP encoder's 8-bit grayscale/filter-0 PNG.
 * Defaults to high-contrast #22488C for other print consumers, with an
 * explicit #7B8FB6 option for digital invoices. Both use the same encoded
 * module matrix and pure white quiet zone. No GD/Imagick dependency.
 */
final class PrismaFiscalBlueQrPng
{
    private const BLUE = "\x22\x48\x8C"; // #22488C.
    public const DIGITAL_INVOICE_RGB = "\x7B\x8F\xB6"; // #7B8FB6.
    private const WHITE = "\xFF\xFF\xFF";
    private const SIGNATURE = "\x89PNG\r\n\x1a\n";

    public static function fromGrayscale(string $png, string $moduleRgb = self::BLUE): string
    {
        if ($moduleRgb !== self::BLUE && $moduleRgb !== self::DIGITAL_INVOICE_RGB) {
            throw SifException::validation('Unsupported fiscal QR color');
        }
        if (!str_starts_with($png, self::SIGNATURE) || strlen($png) > 12_000_000) {
            throw SifException::validation('Fiscal QR PNG is invalid or oversized');
        }
        $offset = 8;
        $length = strlen($png);
        $width = 0;
        $height = 0;
        $imageData = '';
        $sawHeader = false;
        $sawEnd = false;
        $chunks = 0;
        while ($offset + 12 <= $length) {
            if (++$chunks > 100) {
                throw SifException::validation('Fiscal QR PNG contains excessive chunks');
            }
            $size = unpack('N', substr($png, $offset, 4))[1];
            $type = substr($png, $offset + 4, 4);
            if (!is_int($size) || $size < 0 || $size > 12_000_000
                || $offset + 12 + $size > $length) {
                throw SifException::validation('Fiscal QR PNG chunk length invalid');
            }
            $data = substr($png, $offset + 8, $size);
            $crc = substr($png, $offset + 8 + $size, 4);
            if (!hash_equals(pack('N', crc32($type . $data)), $crc)) {
                throw SifException::validation('Fiscal QR PNG chunk integrity failed');
            }
            $offset += 12 + $size;
            if ($type === 'IHDR' && !$sawHeader && $size === 13) {
                [$w, $h] = array_values(unpack('N2', substr($data, 0, 8)));
                $width = $w;
                $height = $h;
                if ($width < 100 || $height !== $width || $width > 2048
                    || substr($data, 8) !== "\x08\x00\x00\x00\x00") {
                    throw SifException::validation('Fiscal QR expects a square 8-bit grayscale PNG');
                }
                $sawHeader = true;
            } elseif ($type === 'IDAT' && $sawHeader) {
                $imageData .= $data;
                if (strlen($imageData) > 12_000_000) {
                    throw SifException::validation('Fiscal QR compressed data is too large');
                }
            } elseif ($type === 'IEND' && $sawHeader && $size === 0) {
                $sawEnd = true;
                break;
            } else {
                // No hidden colors or transparency which could remove the
                // legally required quiet zone or reduce scan contrast.
                throw SifException::validation('Unsupported fiscal QR PNG chunk');
            }
        }
        if (!$sawHeader || !$sawEnd || $imageData === '' || $offset !== $length) {
            throw SifException::validation('Fiscal QR PNG is incomplete');
        }
        $rawSize = ($width + 1) * $height;
        $raw = @gzuncompress($imageData, $rawSize + 1);
        if (!is_string($raw) || strlen($raw) !== $rawSize) {
            throw SifException::validation('Fiscal QR PNG pixel data is invalid');
        }
        $converted = '';
        for ($y = 0; $y < $height; $y++) {
            $rowOffset = $y * ($width + 1);
            if ($raw[$rowOffset] !== "\x00") {
                throw SifException::validation('Fiscal QR PNG has unsupported scanline filter');
            }
            $converted .= "\x00"; // PNG filter 0 in the RGB image.
            for ($x = 0; $x < $width; $x++) {
                $pixel = $raw[$rowOffset + 1 + $x];
                if ($pixel === "\x00") {
                    $converted .= $moduleRgb;
                } elseif ($pixel === "\xFF") {
                    $converted .= self::WHITE;
                } else {
                    throw SifException::validation('Fiscal QR PNG is not binary black/white');
                }
            }
        }
        $compressed = gzcompress($converted, 9);
        if (!is_string($compressed) || $compressed === '') {
            throw SifException::unavailable('Fiscal QR RGB compression failed');
        }
        return self::SIGNATURE
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . self::chunk('IDAT', $compressed)
            . self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $payload): string
    {
        return pack('N', strlen($payload))
            . $type . $payload . pack('N', crc32($type . $payload));
    }
}
