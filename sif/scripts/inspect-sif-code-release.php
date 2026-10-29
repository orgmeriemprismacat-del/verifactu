<?php
declare(strict_types=1);

// Offline code-only inspector: no config load, DB, HTTP, payment or AEAT.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = realpath($argv[1] ?? dirname(__DIR__));
$sourceManifest = dirname(__DIR__) . '/config/pay-domain-deployment.json';
$manifest = json_decode(file_get_contents($sourceManifest), true, 512, JSON_THROW_ON_ERROR);
if ($root === false || !is_dir($root) || !is_array($manifest['sifFiles'] ?? null)) {
    fwrite(STDERR, "SIF manifest or release directory unavailable\n");
    exit(2);
}
$missing = []; $syntax = []; $checked = 0; $additional = 0; $unsafe = [];
$basePhp = [];
foreach ($manifest['sifFiles'] as $relative) {
    if (!is_string($relative) || str_starts_with($relative, '/')
        || str_contains($relative, '..') || str_contains($relative, '\\')) {
        $unsafe[] = (string) $relative;
        continue;
    }
    $filename = $root . '/' . $relative;
    $file = realpath($filename);
    if ($file === false || !is_file($file)
        || is_link($filename) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
        $missing[] = $relative; continue;
    }
    if (str_ends_with($relative, '.php')) $basePhp[$file] = true;
}
// Also inspect the additive UC053/UC091 PHP sources that the builder places
// in PAY but that may not appear in the base JSON manifest.
$scanDirs = ['src', 'public', 'config', 'scripts', 'vendor', 'resources'];
$seen = [];
foreach ($scanDirs as $subdir) {
    $directory = $root . '/' . $subdir;
    if (!is_dir($directory)) continue;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $directory, FilesystemIterator::SKIP_DOTS
    ));
    foreach ($iterator as $entry) {
        if ($entry->isLink()) {
            $unsafe[] = $entry->getPathname();
            continue;
        }
        if (!$entry->isFile() || $entry->getExtension() !== 'php') continue;
        $file = $entry->getRealPath();
        if ($file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
            $unsafe[] = $entry->getPathname();
            continue;
        }
        if (isset($seen[$file])) continue;
        $seen[$file] = true;
        if (!isset($basePhp[$file])) $additional++;
        $checked++;
        try { token_get_all(file_get_contents($file), TOKEN_PARSE); }
        catch (ParseError $error) {
            $syntax[] = ['source' => substr($file, strlen($root) + 1), 'line' => $error->getLine()];
        }
    }
}
$ok = $missing === [] && $syntax === [] && $unsafe === []
    && count($seen) >= count($basePhp);
echo json_encode([
    'code_dependencies_complete' => $ok,
    'scope' => 'base_manifest_plus_all_staged_sif_php_syntax_only',
    'checked_php_files' => $checked,
    'additive_or_generated_php_files' => $additional,
    'missing' => $missing,
    'syntax_errors' => $syntax,
    'unsafe_files' => $unsafe,
    'production_authorized' => false
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($ok ? 0 : 1);
