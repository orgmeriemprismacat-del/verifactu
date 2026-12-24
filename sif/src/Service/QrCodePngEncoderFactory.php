<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class QrCodePngEncoderFactory
{
    /** Worker dependency: resolve the concrete encoder only on the first encode. */
    public static function lazyFromConfig(array $documents): QrCodePngEncoderInterface
    {
        return new LazyQrCodePngEncoder(static fn (): QrCodePngEncoderInterface => self::fromConfig($documents));
    }

    public static function fromConfig(array $documents): QrCodePngEncoderInterface
    {
        $mode = strtolower(trim((string) ($documents['qr_encoder'] ?? 'php')));

        if ($mode === 'php') {
            return new PhpQrCodePngEncoder(
                (string) ($documents['qr_php_library'] ?? self::bundledLibraryPath())
            );
        }

        if ($mode === 'cli') {
            return new QrencodeCliPngEncoder(
                (string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode')
            );
        }

        if ($mode === 'auto') {
            $binary = trim((string) ($documents['qrencode_binary'] ?? '/usr/bin/qrencode'));
            if ($binary !== '' && is_file($binary) && is_executable($binary)) {
                return new QrencodeCliPngEncoder($binary);
            }

            return new PhpQrCodePngEncoder(
                (string) ($documents['qr_php_library'] ?? self::bundledLibraryPath())
            );
        }

        throw SifException::validation('Unsupported QR encoder mode');
    }

    private static function bundledLibraryPath(): string
    {
        return dirname(__DIR__, 2) . '/vendor/phpqrcode/phpqrcode.php';
    }
}
