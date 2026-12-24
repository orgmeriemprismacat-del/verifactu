<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PdfQrReadbackVerifierInterface;
use Prisma\Sif\Exception\SifException;

/**
 * Independent optical verification of an already-rendered PDF.
 * Poppler rasterizes EVERY page and zbarimg decodes the visible QR.
 * pdfimages reports effective image dimensions (not the HTML/CSS requested size).
 * No invoice, personal data or PDF leaves the host.
 */
final class PdfQrReadbackVerifier implements PdfQrReadbackVerifierInterface
{
    public function __construct(
        private string $pdfinfo = '/usr/bin/pdfinfo',
        private string $pdftoppm = '/usr/bin/pdftoppm',
        private string $pdfimages = '/usr/bin/pdfimages',
        private string $zbarimg = '/usr/bin/zbarimg',
        private int $maxPages = 50
    ) {
        foreach ([$this->pdfinfo, $this->pdftoppm, $this->pdfimages, $this->zbarimg] as $binary) {
            if (trim($binary) === '' || !is_file($binary) || !is_executable($binary)) {
                throw new \RuntimeException('Independent PDF QR readback requires pdfinfo, pdftoppm, pdfimages and zbarimg');
            }
        }
        if ($this->maxPages < 1 || $this->maxPages > 200) {
            throw new \InvalidArgumentException('Invalid PDF QR readback page limit');
        }
    }

    public function verify(string $pdfBytes, string $expectedUrl, int $expectedSizeMm): array
    {
        return $this->verifyExpected($pdfBytes, $expectedUrl, $expectedSizeMm);
    }

    /**
     * Only call after verifying the original ALTA explicitly disables fiscal QR.
     * The current invoice layout has no other QR: reject any decoded QR rather
     * than risk misclassifying a fiscal URL. Optical absence is not provenance.
     */
    public function verifyWithoutFiscalQr(string $pdfBytes): array
    {
        return $this->verifyExpected($pdfBytes, null, null);
    }

    private function verifyExpected(string $pdfBytes, ?string $expectedUrl, ?int $expectedSizeMm): array
    {
        $requiresQr = $expectedUrl !== null;
        if (!str_starts_with($pdfBytes, '%PDF-') || strlen($pdfBytes) > 20971520) {
            throw SifException::validation('Invalid or oversized final PDF for QR verification');
        }
        if ($requiresQr && ($expectedUrl === '' || !str_starts_with($expectedUrl, 'https://')
            || preg_match('//u', $expectedUrl) !== 1
            || $expectedSizeMm === null || $expectedSizeMm < 30 || $expectedSizeMm > 40)) {
            throw SifException::validation('Invalid PDF QR readback expectations');
        }

        $directory = sys_get_temp_dir() . '/sif-pdf-readback-' . bin2hex(random_bytes(12));
        if (!mkdir($directory, 0700) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create private PDF readback directory');
        }

        try {
            $file = $directory . '/final.pdf';
            if (file_put_contents($file, $pdfBytes, LOCK_EX) !== strlen($pdfBytes)) {
                throw new \RuntimeException('Could not persist final PDF for readback');
            }
            @chmod($file, 0600);

            $info = $this->command([$this->pdfinfo, $file]);
            if (preg_match('/^Pages:\s*(\d+)\s*$/mi', $info, $match) !== 1) {
                throw SifException::conflict('Could not determine final PDF page count');
            }
            $pages = (int) $match[1];
            if ($pages < 1 || $pages > $this->maxPages) {
                throw SifException::conflict('Final PDF page count exceeds QR verification limit');
            }

            // Extract actual embedded images as well: a 35-mm logo on another
            // page must never be mistaken for a correctly sized QR.
            $images = $this->command([$this->pdfimages, '-list', $file]);
            $imageRows = $this->imageRows($images, !$requiresQr);
            $embeddedPrefix = $directory . '/embedded';
            $this->command([$this->pdfimages, '-png', $file, $embeddedPrefix]);
            $matchedImage = $requiresQr
                ? $this->findEncodedQrImage($imageRows, $embeddedPrefix, $expectedUrl, $expectedSizeMm)
                : null;
            if (!$requiresQr) {
                $this->assertNoEmbeddedQr($imageRows, $embeddedPrefix);
            }

            $decodedPages = [];
            for ($page = 1; $page <= $pages; $page++) {
                $prefix = $directory . '/page';
                $this->command([
                    $this->pdftoppm, '-f', (string) $page, '-l', (string) $page,
                    '-r', '300', '-gray', '-png', '-singlefile', $file, $prefix,
                ]);
                $pngPath = $prefix . '.png';
                if (!is_file($pngPath)) {
                    throw SifException::conflict('Final PDF page rasterization produced no PNG');
                }

                try {
                    // zbarimg reads pixels rasterized from the actual PDF page.
                    // --raw may return multiple lines when more than one QR is present.
                    $decoded = $this->command(
                        [$this->zbarimg, '--quiet', '--raw', '-Sdisable', '-Sqrcode.enable', $pngPath],
                        true
                    );
                } finally {
                    @unlink($pngPath);
                }

                $decoded = rtrim($decoded, "\r\n");
                if ($decoded === '') {
                    continue;
                }
                if (!$requiresQr) {
                    throw SifException::conflict('Unexpected QR in final PDF issued without fiscal QR');
                }
                if (preg_match('//u', $decoded) !== 1 || !hash_equals($expectedUrl, $decoded)) {
                    throw SifException::conflict('Final PDF QR is not the exact expected UTF-8 URL');
                }
                $decodedPages[] = $page;
            }

            if (!$requiresQr) {
                return [
                    'ok' => true,
                    'fiscal_qr_enabled' => false,
                    'qr_absence_verified' => true,
                    'decoded_url_matches' => null,
                    'page_count' => $pages,
                    'qr_page' => null,
                    'qr_size_mm' => null,
                    'expected_size_mm' => null,
                    'raster_dpi' => 300,
                    'payload_hash' => null,
                    'pdf_hash' => hash('sha256', $pdfBytes),
                    'reader' => 'poppler-pdftoppm/zbarimg',
                    'measurement' => null,
                ];
            }

            if (count($decodedPages) !== 1) {
                throw SifException::conflict('Final PDF must contain exactly one independently readable fiscal QR');
            }
            if ($matchedImage['page'] !== $decodedPages[0]) {
                throw SifException::conflict('Final PDF QR size belongs to a different page than optical QR readback');
            }

            return [
                'ok' => true,
                'fiscal_qr_enabled' => true,
                'qr_absence_verified' => false,
                'decoded_url_matches' => true,
                'page_count' => $pages,
                'qr_page' => $decodedPages[0],
                'qr_size_mm' => $matchedImage['size_mm'],
                'expected_size_mm' => $expectedSizeMm,
                'raster_dpi' => 300,
                'payload_hash' => hash('sha256', $expectedUrl),
                'pdf_hash' => hash('sha256', $pdfBytes),
                'reader' => 'poppler-pdftoppm/zbarimg',
                'measurement' => 'pdfimages-effective-ppi',
            ];
        } finally {
            foreach (['page.png', 'final.pdf'] as $basename) {
                @unlink($directory . '/' . $basename);
            }
            foreach (glob($directory . '/embedded-*') ?: [] as $extracted) {
                if (is_file($extracted)) {
                    @unlink($extracted);
                }
            }
            @rmdir($directory);
        }
    }

    /**
     * Enumerate images in the order pdfimages uses for embedded-000.png etc.
     * Index 0 is not necessarily image num 0 on a later page.
     */
    private function imageRows(string $imageListing, bool $allowEmpty = false): array
    {
        $rows = [];
        if ($allowEmpty && preg_match('/^\s*page\s+num\s+type\s+width\s+height\b/mi', $imageListing) !== 1) {
            throw SifException::conflict('Invalid PDF embedded image listing for QR absence verification');
        }
        foreach (preg_split('/\\R/', $imageListing) ?: [] as $line) {
            $parts = preg_split('/\\s+/', trim($line));
            if (!is_array($parts) || count($parts) < 14
                || !ctype_digit((string) $parts[0])
                || !ctype_digit((string) $parts[1])) {
                if ($allowEmpty && preg_match('/^\s*\d/', $line) === 1) {
                    throw SifException::conflict('Malformed embedded image row in QR absence verification');
                }
                continue;
            }
            $width = filter_var($parts[3], FILTER_VALIDATE_INT);
            $height = filter_var($parts[4], FILTER_VALIDATE_INT);
            $xPpi = (float) $parts[12];
            $yPpi = (float) $parts[13];
            $rows[] = [
                'page' => (int) $parts[0],
                'type' => (string) $parts[2],
                'mm_x' => $width !== false && $xPpi > 0 ? $width * 25.4 / $xPpi : 0,
                'mm_y' => $height !== false && $yPpi > 0 ? $height * 25.4 / $yPpi : 0,
            ];
        }
        if ((!$allowEmpty && $rows === []) || count($rows) > 250) {
            throw SifException::conflict('No bounded set of PDF embedded images is available for QR measurement');
        }

        return $rows;
    }

    private function assertNoEmbeddedQr(array $rows, string $prefix): void
    {
        foreach ($rows as $index => $row) {
            if ($row['type'] !== 'image') {
                continue;
            }
            $pngPath = $prefix . '-' . str_pad((string) $index, 3, '0', STR_PAD_LEFT) . '.png';
            if (!is_file($pngPath) || filesize($pngPath) === 0) {
                throw SifException::conflict('Missing extracted image in PDF QR absence verification');
            }
            $decoded = rtrim($this->command(
                [$this->zbarimg, '--quiet', '--raw', '-Sdisable', '-Sqrcode.enable', $pngPath],
                true
            ), "\r\n");
            if ($decoded !== '') {
                throw SifException::conflict('Unexpected embedded QR in PDF issued without fiscal QR');
            }
        }
    }

    private function findEncodedQrImage(
        array $rows,
        string $prefix,
        string $expectedUrl,
        int $expectedSizeMm
    ): array {
        $matches = [];
        foreach ($rows as $index => $row) {
            if ($row['type'] !== 'image') {
                continue;
            }
            $pngPath = $prefix . '-' . str_pad((string) $index, 3, '0', STR_PAD_LEFT) . '.png';
            if (!is_file($pngPath)) {
                // A missing extracted image is never sufficient evidence.
                continue;
            }
            $decoded = rtrim($this->command(
                [$this->zbarimg, '--quiet', '--raw', '-Sdisable', '-Sqrcode.enable', $pngPath],
                true
            ), "\r\n");
            if ($decoded === '') {
                continue;
            }
            if (preg_match('//u', $decoded) !== 1 || !hash_equals($expectedUrl, $decoded)) {
                throw SifException::conflict('Embedded fiscal QR URL differs from immutable expected URL');
            }

            $mmX = $row['mm_x'];
            $mmY = $row['mm_y'];
            if ($mmX < 30 || $mmX > 40 || $mmY < 30 || $mmY > 40
                || abs($mmX - $expectedSizeMm) > 1.5
                || abs($mmY - $expectedSizeMm) > 1.5
                || abs($mmX - $mmY) > 1.5) {
                throw SifException::conflict('Actual embedded QR dimensions are outside the 30-40 mm contract');
            }
            $matches[] = [
                'page' => $row['page'],
                'size_mm' => round(($mmX + $mmY) / 2, 2),
            ];
        }
        if (count($matches) !== 1) {
            throw SifException::conflict('Final PDF must contain exactly one measurable embedded fiscal QR');
        }
        return $matches[0];
    }

    private function command(array $argv, bool $allowNoQr = false): string
    {
        $pipes = [];
        $process = proc_open(
            $argv,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not launch independent PDF QR verification tool');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if ($allowNoQr && $exit === 4 && trim((string) $stdout) === '') {
            return '';
        }
        if ($exit !== 0) {
            // Deliberately avoid exposing internal filesystem paths or invoice URLs.
            throw SifException::conflict('Independent final PDF verification tool failed');
        }
        if (!is_string($stdout) || ($allowNoQr && rtrim($stdout, "\r\n") === '')) {
            throw SifException::conflict('Independent final PDF verification tool returned no output');
        }

        return $stdout;
    }
}
