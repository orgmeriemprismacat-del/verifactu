<?php
declare(strict_types=1);

// CLI only. Run each Dompdf installation in its own PHP process.
// php web/tests/gift_card_font_render_no_db.php
// Synthetic font sample; does not render a real card or use customer data.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (['dom', 'mbstring'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "Missing Dompdf extension: " . $extension . PHP_EOL);
        exit(77);
    }
}
$root = dirname(__DIR__, 2);
$channel = $argv[1] ?? '';
if ($channel === '') {
    if (!function_exists('proc_open')) {
        fwrite(STDERR, "proc_open is required for isolated WEB/PAY rendering." . PHP_EOL);
        exit(77);
    }
    $results = [];
    foreach (['web', 'pay'] as $name) {
        $process = proc_open([PHP_BINARY, __FILE__, $name], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start ' . $name);
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Dompdf render failed: ' . $name);
        }
        $results[$name] = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }
    if ($results['web'] !== $results['pay']) {
        throw new RuntimeException('WEB/PAY Dompdf glyph metrics or page count differ');
    }
    echo json_encode($results['web'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    echo "Gobold WEB/PAY Dompdf font render and metrics PASS" . PHP_EOL;
    exit(0);
}
$directories = [
    'web' => $root . '/web/vendor/dompdf',
    'pay' => $root . '/sif/private/checkout-release/regal/dompdf',
];
if (!isset($directories[$channel])) {
    throw new InvalidArgumentException('Expected web or pay');
}
$runtime = $directories[$channel];
require_once $runtime . '/autoload.inc.php';
$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$pdf = new \Dompdf\Dompdf($options);
$pdf->setPaper('A4', 'landscape');
$metrics = $pdf->getFontMetrics();
$families = [
    'Gobold Bold' => 'gobold_bold_normal_fbe5634b08a8575f11a91df2dca603c2',
    'Gobold CUTS' => 'gobold_cuts_normal_843c35ea3623b39650cdbf98f2cd3fd1',
];
$strings = ['Àngels i Núria', 'Educació inclusiva: tècniques i estratègies', 'ABC123XYZ'];
$report = [];
$html = '<html><head><meta charset="UTF-8"></head><body>';
foreach ($families as $family => $stem) {
    $font = $metrics->getFont($family, 'normal');
    $expected = realpath($runtime . '/vendor/dompdf/dompdf/lib/fonts/' . $stem . '.ttf');
    if (!is_string($font) || $expected === false || realpath($font . '.ttf') !== $expected) {
        throw new RuntimeException('Unexpected font resolution: ' . $family);
    }
    foreach ([13.5, 14.25, 22.5] as $size) {
        foreach ($strings as $sample) {
            $width = $metrics->getTextWidth($sample, $font, $size);
            $height = $metrics->getFontHeight($font, $size);
            if (!is_finite($width) || !is_finite($height) || $width <= 0 || $height <= 0) {
                throw new RuntimeException('Invalid font metrics: ' . $family);
            }
            $report[$family][] = [round($width, 6), round($height, 6)];
        }
    }
    $html .= '<p style="font-family: \''
        . $family . '\'; font-size: 19px;">'
        . htmlspecialchars(implode(' / ', $strings), ENT_QUOTES, 'UTF-8') . '</p>';
}
$pdf->loadHtml($html . '</body></html>', 'UTF-8');
$pdf->render();
$bytes = $pdf->output();
$pages = $pdf->getCanvas()->get_page_count();
if (!str_starts_with($bytes, '%PDF-') || $pages !== 1 || substr_count($bytes, '/FontFile2') < 2) {
    throw new RuntimeException('Expected one PDF page with both TrueType fonts embedded');
}
$report['pages'] = $pages;
echo json_encode($report, JSON_THROW_ON_ERROR);
