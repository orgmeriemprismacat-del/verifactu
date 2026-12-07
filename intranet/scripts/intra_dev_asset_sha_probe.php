<?php
declare(strict_types=1);
/**
 * INTRANET-DEV · read-only runtime asset inventory.
 * Place in private htdocs/scripts/, invoke ONLY with PHP CLI from Comvive.
 * Writes no files, makes no network/database requests, reads no secrets.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$relativeAssets = [
    'js/general.js',
    'js/general_v5.js',
    'js/alumnes-mostrar-alumne.js',
    'js/alumnes-mostrar-alumne-economica-sif.js',
    'js/alumnes-canvi-curs-sif.js',
    'js/alumnes-mostrar-alumne-uc111.js',
    'css/alumnes-genera-factura-abans-pagar.css',
    'css/alumnes-mostrar-alumne.css',
    'css/table-responsive.css',
];

$documentRootPath = dirname(__DIR__) . '/public';
$public = realpath($documentRootPath);
$rootOk = $public !== false && is_dir($public) && !is_link($documentRootPath);
$items = [];
$present = 0;
foreach ($relativeAssets as $relative) {
    $result = ['status' => 'missing'];
    if (!$rootOk) {
        $result['status'] = 'public_root_missing_or_unsafe';
    } else {
        $name = $documentRootPath . '/' . $relative;
        $parent = dirname($name);
        $resolved = realpath($name);
        $safe = is_string($resolved)
            && str_starts_with($resolved, $public . DIRECTORY_SEPARATOR)
            && !is_link($name)
            && !is_link($parent)
            && is_file($resolved);
        if ($resolved !== false && !$safe) {
            $result['status'] = 'unsafe_path';
        } elseif ($safe) {
            $size = filesize($resolved);
            if (!is_int($size) || $size > 4194304) {
                $result['status'] = 'invalid_size';
            } else {
                $content = @file_get_contents($resolved);
                if (!is_string($content)) {
                    $result['status'] = 'unreadable';
                } else {
                    $result = [
                        'status' => 'present',
                        'bytes' => strlen($content),
                        'git_blob_sha1' => sha1('blob ' . strlen($content) . "\0" . $content),
                        'sha256' => hash('sha256', $content),
                    ];
                    ++$present;
                }
            }
        }
    }
    $items[$relative] = $result;
}

$report = [
    'probe' => 'INTRA_DEV_RUNTIME_ASSET_SHA_V1',
    'tested_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'php_sapi' => PHP_SAPI,
    'scope' => 'public/js and public/css, fixed allowlist only',
    'status' => $present === count($relativeAssets) ? 'INVENTORY_COMPLETE' : 'INVENTORY_INCOMPLETE',
    'present' => $present,
    'expected' => count($relativeAssets),
    'assets' => $items,
];
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($present === count($relativeAssets) ? 0 : 2);
