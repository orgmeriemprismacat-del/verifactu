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
        if (!str_starts_with($pdfBytes, '%PDF-') || strlen($pdfBytes) > 20971520) {
            throw SifException::validation('Invalid or oversized final PDF for QR verification');
        }
        if ($expectedUrl === '' || !str_starts_with($expectedUrl, 'https://')
            || preg_match('//u', $expectedUrl) !== 1
            || $expectedSizeMm < 30 || $expectedSizeMm > 40) {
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

            $images = $this->command([$this->pdfimages, '-list', $file]);
            $sizeMm = $this->assertEffectiveQrSize($images, $expectedSizeMm);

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
                if (preg_match('//u', $decoded) !== 1 || !hash_equals($expectedUrl, $decoded)) {
                    throw SifException::conflict('Final PDF QR is not the exact expected UTF-8 URL');
                }
                $decodedPages[] = $page;
            }

            if (count($decodedPages) !== 1) {
                throw SifException::conflict('Final PDF must contain exactly one independently readable fiscal QR');
            }

            return [
                'ok' => true,
                'decoded_url_matches' => true,
                'page_count' => $pages,
                'qr_page' => $decodedPages[0],
                'qr_size_mm' => $sizeMm,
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
            @rmdir($directory);
        }
    }

    private function assertEffectiveQrSize(string $imageListing, int $expected): float
    {
        $sizes = [];
        foreach (preg_split('/\R/', $imageListing) ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line));
            // pdfimages -list: page num type width height color comp bpc
            // enc interp object ID x-ppi y-ppi size ratio.
            if (!is_array($parts) || count($parts) < 14
                || !ctype_digit((string) $parts[0])
                || ($parts[2] ?? '') !== 'image') {
                continue;
            }
            $w = filter_var($parts[3], FILTER_VALIDATE_INT);
            $h = filter_var($parts[4], FILTER_VALIDATE_INT);
            $xPpi = (float) $parts[12];
            $yPpi = (float) $parts[13];
            if ($w === false || $h === false || $xPpi <= 0 || $yPpi <= 0) {
                continue;
            }
            $mmX = $w * 25.4 / $xPpi;
            $mmY = $h * 25.4 / $yPpi;
            if ($mmX >= 30 && $mmX <= 40 && $mmY >= 30 && $mmY <= 40
                && abs($mmX - $expected) <= 1.5
                && abs($mmY - $expected) <= 1.5
                && abs($mmX - $mmY) <= 1.5) {
                $sizes[] = round(($mmX + $mmY) / 2, 2);
            }
        }
        if ($sizes === []) {
            throw SifException::conflict('Final PDF has no QR-sized image with verified physical dimensions');
        }

        return $sizes[0];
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
        if (!is_string($stdout)) {
            throw SifException::conflict('Independent final PDF verification tool returned no output');
        }

        return $stdout;
    }
}
