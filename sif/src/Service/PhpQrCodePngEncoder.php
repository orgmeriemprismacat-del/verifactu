<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class PhpQrCodePngEncoder implements QrCodePngEncoderInterface
{
    public function __construct(
        private string $libraryPath,
        private int $pixelsPerModule = 8,
        private int $marginModules = 4
    ) {
        $this->libraryPath = trim($this->libraryPath);
        if ($this->libraryPath === '' || !is_file($this->libraryPath) || !is_readable($this->libraryPath)) {
            throw new \RuntimeException('Bundled PHP QR library is not available');
        }

        $this->pixelsPerModule = max(1, min(20, $this->pixelsPerModule));
        $this->marginModules = max(4, min(16, $this->marginModules));

        if (!function_exists('gzcompress')) {
            throw new \RuntimeException('PHP zlib support is required for pure-PHP QR PNG generation');
        }
    }

    public function encode(string $payload, string $errorCorrection = 'M'): string
    {
        $payload = trim($payload);
        $level = strtoupper(trim($errorCorrection));

        if ($payload === '' || !in_array($level, ['L', 'M', 'Q', 'H'], true)) {
            throw SifException::validation('Invalid QR payload or error-correction level');
        }

        // The AEAT URL builder percent-encodes UTF-8 using RFC3986, so the QR
        // encoder receives a canonical printable-ASCII URL. Keep this adapter
        // deliberately narrow instead of relying on legacy raw-byte code paths.
        if (preg_match('/^[\\x20-\\x7E]+$/D', $payload) !== 1) {
            throw SifException::validation('QR payload must be an RFC3986 printable-ASCII URL');
        }

        require_once $this->libraryPath;

        if (!class_exists('QRencode')) {
            throw new \RuntimeException('Bundled PHP QR library did not expose QRencode');
        }

        $encoder = new \QRencode();
        $encoder->eightbit = false;
        $encoder->version = 0;
        $encoder->level = match ($level) {
            'L' => QR_ECLEVEL_L,
            'M' => QR_ECLEVEL_M,
            'Q' => QR_ECLEVEL_Q,
            'H' => QR_ECLEVEL_H,
        };

        $matrix = $encoder->encode($payload, false);
        if (!is_array($matrix) || $matrix === []) {
            throw SifException::conflict('Pure-PHP QR encoder returned an empty matrix');
        }

        $width = strlen((string) $matrix[0]);
        if ($width < 21 || count($matrix) !== $width) {
            throw SifException::conflict('Pure-PHP QR encoder returned an invalid matrix');
        }

        foreach ($matrix as $row) {
            if (!is_string($row) || strlen($row) !== $width || preg_match('/^[01]+$/D', $row) !== 1) {
                throw SifException::conflict('Pure-PHP QR encoder returned malformed matrix data');
            }
        }

        $png = $this->renderPng($matrix);
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw SifException::conflict('Pure-PHP QR encoder did not produce a valid PNG');
        }

        return $png;
    }

    /**
     * Render an 8-bit grayscale PNG without GD/Imagick so FTP-only hosting does
     * not need a QR binary or an image extension.
     *
     * @param list<string> $matrix
     */
    private function renderPng(array $matrix): string
    {
        $modules = count($matrix);
        $scale = $this->pixelsPerModule;
        $margin = $this->marginModules;
        $pixelWidth = ($modules + (2 * $margin)) * $scale;

        if ($pixelWidth < 1 || $pixelWidth > 4096) {
            throw SifException::validation('QR PNG dimensions are outside the supported range');
        }

        $whiteModule = str_repeat("\xFF", $scale);
        $blackModule = str_repeat("\x00", $scale);
        $marginPixels = str_repeat("\xFF", $margin * $scale);
        $whiteRow = str_repeat("\xFF", $pixelWidth);
        $raw = '';

        for ($i = 0; $i < $margin * $scale; $i++) {
            $raw .= "\x00" . $whiteRow;
        }

        foreach ($matrix as $row) {
            $pixelRow = $marginPixels;
            $length = strlen($row);
            for ($x = 0; $x < $length; $x++) {
                $pixelRow .= $row[$x] === '1' ? $blackModule : $whiteModule;
            }
            $pixelRow .= $marginPixels;

            for ($i = 0; $i < $scale; $i++) {
                $raw .= "\x00" . $pixelRow;
            }
        }

        for ($i = 0; $i < $margin * $scale; $i++) {
            $raw .= "\x00" . $whiteRow;
        }

        $compressed = gzcompress($raw, 9);
        if (!is_string($compressed) || $compressed === '') {
            throw new \RuntimeException('Could not compress pure-PHP QR PNG bytes');
        }

        $ihdr = pack('NNCCCCC', $pixelWidth, $pixelWidth, 8, 0, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            . $this->pngChunk('IHDR', $ihdr)
            . $this->pngChunk('IDAT', $compressed)
            . $this->pngChunk('IEND', '');
    }

    private function pngChunk(string $type, string $data): string
    {
        $crc = crc32($type . $data);

        return pack('N', strlen($data))
            . $type
            . $data
            . pack('N', $crc);
    }
}
