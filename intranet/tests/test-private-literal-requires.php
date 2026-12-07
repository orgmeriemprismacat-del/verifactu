<?php
declare(strict_types=1);
/**
 * Static audit of fixed PHP include/require paths after physical relocation.
 * Never executes included code, sends requests or connects to a database.
 * Dynamic includes remain outside the scope of this check.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$files = glob($root . '/*.php') ?: [];
foreach (['app', 'public', 'templates', 'config', 'database', 'cli', 'scripts',
    'ajax', 'inc', 'integration', 'legacy-idpag', 'prototypes', 'uc130'] as $dir) {
    $path = $root . '/' . $dir;
    if (!is_dir($path) || is_link($path)) continue;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $entry) {
        if ($entry->isFile() && strtolower($entry->getExtension()) === 'php') {
            $files[] = $entry->getPathname();
        }
    }
}
$files = array_values(array_unique($files));
sort($files, SORT_STRING);
$checked = 0;
$literalIncludes = 0;
$dynamicIncludes = 0;
$missing = [];
$external = [];
$invalid = [];
$rootReal = realpath($root);
foreach ($files as $file) {
    $relative = str_replace('\\', '/', substr($file, strlen($root) + 1));
    if (is_link($file) || !is_file($file) || !is_readable($file)) {
        $invalid[] = $relative . ':UNREADABLE_OR_LINK';
        continue;
    }
    $source = file_get_contents($file);
    if (!is_string($source)) { $invalid[] = $relative . ':NOT_TEXT'; continue; }
    $checked++;
    $tokens = token_get_all($source);
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token) || !in_array($token[0], [T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE], true)) continue;
        $line = $token[2];
        $expression = '';
        $level = 0;
        for ($j = $i + 1; $j < $count; $j++) {
            $next = $tokens[$j];
            $part = is_array($next) ? $next[1] : $next;
            if (is_array($next) && in_array($next[0], [T_COMMENT, T_DOC_COMMENT], true)) continue;
            if ($part === ';' && $level === 0) break;
            if ($part === '(') $level++;
            elseif ($part === ')') $level--;
            $expression .= $part;
        }
        if (!preg_match('~^\s*\(?\s*(?<base>__DIR__|dirname\s*\(\s*__DIR__\s*(?:,\s*[1-9][0-9]?)?\s*\))\s*\.\s*([\x27\x22])(?<suffix>[^\x27\x22]+)\2\s*\)?\s*$~D', $expression, $m)) {
            $dynamicIncludes++;
            continue;
        }
        $literalIncludes++;
        $base = dirname($file);
        if ($m['base'] !== '__DIR__') {
            $depth = preg_match('~,\s*([1-9][0-9]?)\s*\)~', $m['base'], $depthMatch)
                ? (int) $depthMatch[1] : 1;
            $base = dirname($base, $depth);
        }
        $requested = $base . '/' . ltrim($m['suffix'], '/');
        $resolved = realpath($requested);
        $label = $relative . ':' . $line . ':' . $m['suffix'];
        if ($resolved === false || !is_file($resolved) || is_link($requested)) {
            $missing[] = $label;
        } elseif ($rootReal === false || !str_starts_with($resolved, $rootReal . DIRECTORY_SEPARATOR)) {
            $external[] = $label;
        }
        $i = $j;
    }
}
sort($missing, SORT_STRING);
sort($external, SORT_STRING);
sort($invalid, SORT_STRING);
$pass = $invalid === [] && $missing === [] && $checked > 0 && $literalIncludes > 0;
echo json_encode([
    'audit' => 'INTRA_PRIVATE_LITERAL_INCLUDES_V1',
    'status' => $pass ? 'STATIC_LITERAL_INCLUDES_RESOLVE' : 'NO_GO_LITERAL_INCLUDE_PATHS',
    'php_files_scanned' => $checked,
    'fixed_path_includes' => $literalIncludes,
    'dynamic_or_complex_includes_not_proved' => $dynamicIncludes,
    'missing_or_symlinked_targets' => array_slice($missing, 0, 100),
    'missing_target_count' => count($missing),
    'external_resolved_targets_review' => array_slice($external, 0, 30),
    'source_issues' => $invalid,
    'safe_to_deploy' => false,
    'http_and_server_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($pass ? 0 : 2);
