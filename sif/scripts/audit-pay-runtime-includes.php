<?php
declare(strict_types=1);

/**
 * Read-only audit of literal PHP include/require dependencies within a
 * mounted private PAY checkout. No code is executed, no DB calls or secrets.
 *
 * php sif/scripts/audit-pay-runtime-includes.php /abs/private/staged-checkout
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = isset($argv[1]) && is_string($argv[1]) ? realpath($argv[1]) : false;
if (!is_string($root) || !is_dir($root)) {
    fwrite(STDERR, "CHECKOUT_RUNTIME_NOT_FOUND\n");
    exit(2);
}
$root = rtrim($root, DIRECTORY_SEPARATOR);
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
$missing = [];
$checked = 0;
$unresolved = 0;
foreach ($files as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $current = $file->getPathname();
    $relative = ltrim(substr($current, strlen($root)), DIRECTORY_SEPARATOR);
    $tokens = token_get_all((string) file_get_contents($current));
    $count = count($tokens);
    for ($i = 0; $i < $count; ++$i) {
        $token = $tokens[$i];
        if (!is_array($token) || !in_array($token[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
            continue;
        }
        ++$checked;
        $j = $i + 1;
        while ($j < $count && (
            (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE)
            || $tokens[$j] === '('
        )) {
            ++$j;
        }
        if ($j >= $count || !is_array($tokens[$j])
            || $tokens[$j][0] !== T_CONSTANT_ENCAPSED_STRING) {
            // Dynamic expression; verify with browser and business E2E.
            ++$unresolved;
            continue;
        }
        $quoted = $tokens[$j][1];
        $value = substr($quoted, 1, -1);
        if (!is_string($value) || $value === '' || str_contains($value, '$')
            || str_contains($value, '://') || str_contains($value, "\0")) {
            ++$unresolved;
            continue;
        }
        $candidateBases = [
            dirname($current),
            $root,
            $root . '/ajax',
            $root . '/inc',
        ];
        $found = false;
        foreach ($candidateBases as $base) {
            if (is_file($base . '/' . $value)) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $missing[$relative . ':' . (int) ($token[2] ?? 0) . ':' . $value] = [
                'source' => $relative,
                'line' => $token[2] ?? 0,
                'include' => $value,
            ];
        }
    }
}
ksort($missing);
$result = [
    'ok' => $missing === [],
    'scope' => 'literal_include_statics_only',
    'audited_literal_and_dynamic_operations' => $checked,
    'dynamic_includes_not_resolved' => $unresolved,
    'missing_literal_include_count' => count($missing),
    'missing_literal_includes' => array_values($missing),
    'production_authorized' => false,
];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit($missing === [] ? 0 : 1);
