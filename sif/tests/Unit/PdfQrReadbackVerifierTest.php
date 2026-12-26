<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PdfQrReadbackVerifier;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Protocol tests. Fake CLI executables exercise page traversal, PDF image PPI
 * measurement and fail-closed decisions; they are NOT optical E2E evidence.
 */
final class PdfQrReadbackVerifierTest
{
    public function testFinalPdfMultipageAndUtf8ExactMatch(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }
        $dir = $this->binaries();
        $url = 'https://example.test/ValidarQR?numserie=R1-%C3%80-001';
        putenv('SIF_READBACK_TEST_URL=' . $url);
        putenv('SIF_READBACK_TEST_CASE=pass');
        try {
            $actual = $this->verifier($dir)->verify('%PDF-1.7 synthetic', $url, 35);
            Assert::same(true, $actual['ok']);
            Assert::same(true, $actual['decoded_url_matches']);
            Assert::same(2, $actual['page_count']);
            Assert::same(2, $actual['qr_page']);
            Assert::same(hash('sha256', $url), $actual['payload_hash']);
            Assert::same(hash('sha256', '%PDF-1.7 synthetic'), $actual['pdf_hash']);
            Assert::same(true, abs($actual['qr_size_mm'] - 35) < 0.2);
        } finally {
            $this->cleanup($dir);
        }
    }

    public function testRejectsNullUnreadableAndMismatchedPdfQr(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }
        $dir = $this->binaries();
        $url = 'https://example.test/ValidarQR?numserie=R1-%C3%80-001';
        putenv('SIF_READBACK_TEST_URL=' . $url);
        try {
            foreach (['none', 'different', 'duplicate', 'wrong_img', 'wrong_page'] as $case) {
                putenv('SIF_READBACK_TEST_CASE=' . $case);
                Assert::throws(SifException::class, function () use ($dir, $url): void {
                    $this->verifier($dir)->verify('%PDF-1.7 synthetic', $url, 35);
                }, 409);
            }
            putenv('SIF_READBACK_TEST_CASE=pass');
            Assert::throws(SifException::class, function () use ($dir, $url): void {
                $this->verifier($dir)->verify('%PDF-1.7 synthetic', $url, 40);
            }, 409);
        } finally {
            $this->cleanup($dir);
        }
    }

    public function testExplicitNoQrReadsAllPagesAndEmbeddedImages(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }
        $dir = $this->binaries();
        putenv('SIF_READBACK_TEST_URL=https://example.test/ValidarQR');
        try {
            foreach (['none', 'no_images'] as $case) {
                putenv('SIF_READBACK_TEST_CASE=' . $case);
                $result = $this->verifier($dir)->verifyWithoutFiscalQr('%PDF-1.7 synthetic');
                Assert::same(true, $result['qr_absence_verified']);
                Assert::same(false, $result['fiscal_qr_enabled']);
                Assert::same(2, $result['page_count']);
                Assert::same(null, $result['qr_size_mm']);
                Assert::same(null, $result['decoded_url_matches']);
                Assert::same(hash('sha256', '%PDF-1.7 synthetic'), $result['pdf_hash']);
            }
            foreach (['pass', 'page_only', 'embedded_only', 'decoder_error', 'missing_image', 'raster_error', 'empty_success', 'bad_listing'] as $case) {
                putenv('SIF_READBACK_TEST_CASE=' . $case);
                Assert::throws(SifException::class, function () use ($dir): void {
                    $this->verifier($dir)->verifyWithoutFiscalQr('%PDF-1.7 synthetic');
                }, 409);
            }
        } finally {
            $this->cleanup($dir);
        }
    }

    private function verifier(string $dir): PdfQrReadbackVerifier
    {
        return new PdfQrReadbackVerifier(
            $dir . '/pdfinfo',
            $dir . '/pdftoppm',
            $dir . '/pdfimages',
            $dir . '/zbarimg',
            5
        );
    }

    private function binaries(): string
    {
        $dir = sys_get_temp_dir() . '/sif-test-pdf-qr-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $script = <<<'PHP'
#!/usr/bin/env php
<?php
$name = basename(__FILE__);
$mode = getenv('SIF_READBACK_TEST_CASE') ?: 'pass';
$url = getenv('SIF_READBACK_TEST_URL') ?: '';
if ($name === 'pdfinfo') {
    echo "Pages:          2\n";
    exit(0);
}
if ($name === 'pdfimages') {
    if (($argv[1] ?? '') === '-png') {
        $prefix = $argv[count($argv) - 1];
        if (!in_array($mode, ['no_images', 'missing_image'], true)) {
            file_put_contents($prefix . '-000.png', 'EMBEDDED-QR');
        }
        if ($mode === 'wrong_img') {
            file_put_contents($prefix . '-001.png', 'EMBEDDED-LOGO');
        }
        exit(0);
    }
    if ($mode === 'bad_listing') {
        echo "invalid listing\n";
        exit(0);
    }
    echo "page num type width height color comp bpc enc interp object ID x-ppi y-ppi size ratio\n";
    if ($mode === 'no_images') {
        exit(0);
    }
    if ($mode === 'wrong_img') {
        echo "   2   0 image 100 100 rgb 3 8 image no 12 0 200 200 150K 25%\n";
        echo "   2   1 image 400 400 rgb 3 8 image no 13 0 290 290 150K 25%\n";
    } else {
        echo ($mode === 'wrong_page' ? '   1   0 image' : '   2   0 image')
            . " 400 400 rgb 3 8 image no 12 0 290 290 150K 25%\n";
    }
    exit(0);
}
if ($name === 'pdftoppm') {
    if ($mode === 'raster_error') {
        exit(1);
    }
    $prefix = $argv[count($argv) - 1];
    $i = array_search('-f', $argv, true);
    $page = $argv[$i + 1] ?? '';
    file_put_contents($prefix . '.png', "PAGE:" . $page);
    exit(0);
}
if ($name === 'zbarimg') {
    $input = file_get_contents($argv[count($argv) - 1]);
    if ($mode === 'decoder_error') {
        exit(2);
    }
    if ($mode === 'empty_success') {
        echo "\n";
        exit(0);
    }
    if ($mode === 'no_images' || $mode === 'none'
        || ($mode === 'page_only' && $input === 'EMBEDDED-QR')
        || ($mode === 'embedded_only' && str_starts_with($input, 'PAGE:'))
        || $input === 'EMBEDDED-LOGO'
        || ($input === 'PAGE:1' && $mode !== 'duplicate')) {
        exit(4);
    }
    echo $mode === 'different' ? "https://wrong.test/qr\n" : ($url . "\n");
    exit(0);
}
exit(1);
PHP;
        foreach (['pdfinfo', 'pdfimages', 'pdftoppm', 'zbarimg'] as $binary) {
            $path = $dir . '/' . $binary;
            // Linux shebangs cannot contain the CR from a Windows checkout.
            file_put_contents($path, str_replace("\r\n", "\n", $script));
            chmod($path, 0700);
        }
        return $dir;
    }

    private function cleanup(string $dir): void
    {
        putenv('SIF_READBACK_TEST_CASE');
        putenv('SIF_READBACK_TEST_URL');
        foreach (['pdfinfo', 'pdfimages', 'pdftoppm', 'zbarimg'] as $binary) {
            @unlink($dir . '/' . $binary);
        }
        @rmdir($dir);
    }
}
