<?php
declare(strict_types=1);

// No database, no invoice and no SMTP: a relocated tFPDF font cache regression.
$vendor = dirname(__DIR__) . '/vendor/tfpdf';
$source = getenv('TFPDF_TEST_FONT') ?: $vendor . '/font/unifont/DejaVuSans.ttf';
if (!is_file($source) || !is_readable($source)) {
    throw new RuntimeException('Test TrueType font missing');
}
$root = sys_get_temp_dir() . '/tfpdf-cache-' . bin2hex(random_bytes(8));
$fonts = $root . '/unifont';
if (!mkdir($fonts, 0700, true)) {
    throw new RuntimeException('Cannot create isolated test font directory');
}
try {
    copy($source, $fonts . '/test.ttf');
    // Simulate cached PHP from a former environment and a partial binary cache.
    $stale = '<?php throw new RuntimeException("STALE_CACHE_EXECUTED");';
    file_put_contents($fonts . '/test.mtx.php', $stale);
    file_put_contents($fonts . '/test.cw127.php', $stale);
    file_put_contents($fonts . '/test.cw.dat', 'partial');
    define('FPDF_FONTPATH', $root);
    require_once $vendor . '/font/unifont/ttfonts.php';
    require_once $vendor . '/tfpdf.php';

    for ($i = 0; $i < 2; ++$i) {
        $pdf = new tFPDF();
        $pdf->AddPage();
        $pdf->AddFont('Test', '', 'test.ttf', true);
        $pdf->SetFont('Test', '', 12);
        $pdf->Cell(0, 10, 'Prova: pagament d’inscripció — 1,00 €');
        $bytes = $pdf->Output('S');
        if (!str_starts_with($bytes, '%PDF-') || !str_contains($bytes, '/FontFile2')
            || preg_match('/%%EOF[\s]*\z/', $bytes) !== 1) {
            throw new RuntimeException('Invalid PDF output');
        }
    }

    if (file_get_contents($fonts . '/test.mtx.php') !== $stale
        || file_get_contents($fonts . '/test.cw127.php') !== $stale
        || file_get_contents($fonts . '/test.cw.dat') !== 'partial') {
        throw new RuntimeException('Legacy disk cache was modified');
    }

    // Both entry points must throw instead of terminating the worker.
    try {
        (new TTFontFile())->getMetrics($fonts . '/missing.ttf');
        throw new LogicException('Missing font accepted');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'TFPDF_FONT_OPEN_FAILED') {
            throw $exception;
        }
    }
    try {
        $subset = [65];
        (new TTFontFile())->makeSubset($fonts . '/missing.ttf', $subset);
        throw new LogicException('Missing subset font accepted');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'TFPDF_FONT_OPEN_FAILED') {
            throw $exception;
        }
    }
    file_put_contents($fonts . '/invalid.ttf', 'OTTO' . str_repeat("\0", 128));
    try {
        (new tFPDF())->AddFont('Invalid', '', 'invalid.ttf', true);
        throw new LogicException('Invalid font accepted');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'TFPDF_FONT_FORMAT_INVALID') {
            throw $exception;
        }
    }
    echo "PASS: relocated cache ignored, two Unicode PDFs rendered, font failures catchable\n";
} finally {
    foreach (glob($fonts . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($fonts);
    rmdir($root);
}
