<?php
declare(strict_types=1);
/**
 * CLI-only, read-only inventory of transitional private PHP bridges.
 * Never deletes code, changes config or contacts a DB. Run against a full checkout.
 *
 * Exit 2 = final tree still depends on legacy bridges, not a deployable GO.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$bridges = [];
foreach (glob($root . '/*.php') ?: [] as $path) {
    if (is_link($path) || !is_readable($path)) continue;
    $name = basename($path);
    $src = file_get_contents($path);
    $canonical = null;
    if (is_string($src) && preg_match('~/(app/(?:pages/)?|cli/)([A-Za-z0-9_.-]+\.php)~', $src, $match)) {
        $canonical = $match[1] . $match[2];
    }
    $bridges[$name] = [
        'canonical' => $canonical, 'thin' => is_string($src) && strlen($src) <= 512,
        'runtime_references' => [], 'test_references' => [],
    ];
}
// AJAX and inc/ private bridges are also transitional and block a clean tree.
$ajaxBridgeCount = 0;
if (is_dir($root . '/ajax')) {
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/ajax', FilesystemIterator::SKIP_DOTS)
    ) as $item) {
        if ($item->isFile() && !$item->isLink() && $item->getExtension() === 'php') {
            ++$ajaxBridgeCount;
        }
    }
}
$incBridgeCount = count(glob($root . '/inc/*.php') ?: []);
$files = [];
foreach (['app', 'cli', 'templates', 'scripts', 'uc130', 'tests', 'tools', 'public'] as $directory) {
    $dir = $root . '/' . $directory;
    if (!is_dir($dir) || is_link($dir)) continue;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $item) {
        if ($item->isFile() && !$item->isLink()
            && in_array(strtolower($item->getExtension()), ['php', 'py', 'cjs', 'js'], true)) {
            $files[] = $item->getPathname();
        }
    }
}
$dynamicIncludes = [];
$filesChecked = 0;
foreach ($files as $path) {
    $source = file_get_contents($path);
    if (!is_string($source)) continue;
    ++$filesChecked;
    $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
    $isTest = str_starts_with($relative, 'tests/')
        || str_starts_with($relative, 'tools/');
    $lines = preg_split('/\r\n|\r|\n/', $source) ?: [];
    foreach ($lines as $index => $line) {
        if (!preg_match('/(?:require|include)(?:_once)?\b|file_exists\s*\(|is_file\s*\(/i', $line)) continue;
        if (preg_match('/\b(?:require|include)(?:_once)?\s*(?:\(?\s*)?\$[A-Za-z_][A-Za-z0-9_]*/i', $line)
            && !preg_match('~/(?:app/|cli/)~', $line)) {
            $dynamicIncludes[] = $relative . ':' . ($index + 1);
        }
        preg_match_all('~(?<![A-Za-z0-9_.-])([A-Za-z0-9_.-]+\.php)(?![A-Za-z0-9_.-])~', $line, $names);
        foreach (array_unique($names[1]) as $name) {
            if (!isset($bridges[$name])) continue;
            // A direct canonical app/ include is not a dependency on a shim.
            if (str_contains($line, '/app/' . $name)
                || str_contains($line, '/app/pages/' . $name)
                || str_contains($line, '/cli/' . $name)) continue;
            $bucket = $isTest ? 'test_references' : 'runtime_references';
            $bridges[$name][$bucket][] = $relative . ':' . ($index + 1);
        }
    }
}
$unresolved = [];
$runtimeUsed = [];
$testOnly = [];
foreach ($bridges as $name => $info) {
    if (!$info['thin'] || $info['canonical'] === null
        || !is_file($root . '/' . $info['canonical'])) {
        $unresolved[] = $name;
    }
    if ($info['runtime_references'] !== []) $runtimeUsed[] = $name;
    elseif ($info['test_references'] !== []) $testOnly[] = $name;
}
sort($unresolved, SORT_STRING);
sort($runtimeUsed, SORT_STRING);
sort($testOnly, SORT_STRING);
$dynamicIncludes = array_values(array_unique($dynamicIncludes));
sort($dynamicIncludes, SORT_STRING);
echo json_encode([
    'audit' => 'INTRA_PRIVATE_COMPAT_BRIDGES_V1',
    'status' => count($bridges) === 0 && $ajaxBridgeCount === 0 && $incBridgeCount === 0 && !$unresolved && !$dynamicIncludes
        ? 'NO_ROOT_BRIDGES_STATIC_CHECK_ONLY' : 'NO_GO_LEGACY_CONSUMERS',
    'root_php_bridges' => count($bridges),
    'legacy_ajax_bridges' => $ajaxBridgeCount,
    'legacy_inc_bridges' => $incBridgeCount,
    'files_scanned' => $filesChecked,
    'bridges_used_by_runtime' => $runtimeUsed,
    'bridges_used_by_tests_only' => $testOnly,
    'unresolved_bridge_targets' => $unresolved,
    'dynamic_include_sites' => $dynamicIncludes,
    'removal_automated' => false,
    'safe_to_deploy' => false,
    'warning' => 'Static literal references only. Dynamic paths, server files and HTTP behavior need separate review.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit(count($bridges) === 0 && $ajaxBridgeCount === 0 && $incBridgeCount === 0
    && !$unresolved && !$dynamicIncludes ? 0 : 2);
