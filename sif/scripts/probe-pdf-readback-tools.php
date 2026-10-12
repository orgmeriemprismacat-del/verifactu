<?php
declare(strict_types=1);

// Read-only inventory. No configuration, database, invoices or secrets loaded.
$tools = [];
foreach (['pdfinfo', 'pdftoppm', 'pdfimages', 'zbarimg'] as $name) {
    $path = '/usr/bin/' . $name;
    $tools[$name] = ['file' => is_file($path), 'executable' => is_executable($path)];
}
$functions = [];
foreach (['proc_open', 'proc_close', 'stream_get_contents', 'imagecreate', 'mb_strlen'] as $name) {
    $functions[$name] = function_exists($name);
}
$ready = !in_array(false, $functions, true);
foreach ($tools as $tool) {
    $ready = $ready && $tool['file'] && $tool['executable'];
}
if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
}
echo json_encode([
    'status' => $ready ? 'TOOLS_PRESENT_NOT_VERIFIED' : 'NOT_VERIFIED',
    'php_version' => PHP_VERSION,
    'sapi' => PHP_SAPI,
    'functions' => $functions,
    'tools' => $tools,
    'note' => 'Presence only; does not prove successful execution or PDF QR readback. Remove temporary HTTP copy after use.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
