<?php
declare(strict_types=1);
/**
 * Full checkout static audit of canonical private PHP includes.
 * This checker does not execute the included files or connect to databases.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$app = $root . '/app';
$violations = [];
$checked = 0;
$controllers = ['pages' => 0, 'ajax' => 0];
if (!is_dir($app) || is_link($app)) {
    fwrite(STDERR, "NO_GO_MISSING_PRIVATE_APP\n"); exit(2);
}
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS)
);
foreach ($files as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($app) + 1));
    if ($file->isLink() || !$file->isReadable()) {
        $violations[] = $rel . ':SYMLINK_OR_UNREADABLE';
        continue;
    }
    $checked++;
    if (str_starts_with($rel, 'pages/')) $controllers['pages']++;
    if (str_starts_with($rel, 'ajax/')) $controllers['ajax']++;
    $source = file_get_contents($file->getPathname());
    if (!is_string($source)) { $violations[] = $rel . ':UNREADABLE'; continue; }
    $lines = preg_split('/\r\n|\r|\n/', $source) ?: [];
    foreach ($lines as $index => $line) {
        if (!preg_match('/\b(?:require|include)(?:_once)?\b|\b(?:is_file|file_exists)\s*\(/', $line)) continue;
        // app/*.php => dirname(__DIR__) points to legacy root
        // app/pages and app/ajax/... => dirname(__DIR__, 2|3) is legacy root
        $rootDepth = str_contains($rel, '/') ? '[23]' : '1';
        $parentExpr = $rootDepth === '1'
            ? 'dirname\(__DIR__\)'
            : 'dirname\(__DIR__,\s*' . $rootDepth . '\)';
        $pattern = '~(?:\$root|\$intranetRoot|' . $parentExpr
            . ')\s*\.\s*[\x27\x22]/([A-Za-z][A-Za-z0-9_.-]*\.php)[\x27\x22]~';
        if (preg_match_all($pattern, $line, $matches)) {
            foreach ($matches[1] as $classFile) {
                if (is_file($app . '/' . $classFile)) {
                    $violations[] = $rel . ':' . ($index + 1)
                        . ':BRIDGE_DEPENDENCY_' . $classFile;
                }
            }
        }
        if (preg_match('~(?:\$root|' . $parentExpr
            . ')\s*\.\s*[\x27\x22]/[\x27\x22]\s*\.\s*\$class\s*\.\s*[\x27\x22]\.php[\x27\x22]~', $line)) {
            $violations[] = $rel . ':' . ($index + 1) . ':DYNAMIC_ROOT_CLASS';
        }
        // No direct PHP class inclusion from DocumentRoot.
        if (preg_match('~(?:require|include)(?:_once)?\s+[^;]*[\x27\x22]/public/(?:app|inc|templates)/~', $line)) {
            $violations[] = $rel . ':' . ($index + 1) . ':PRIVATE_FROM_PUBLIC';
        }
    }
}
$violations = array_values(array_unique($violations));
sort($violations, SORT_STRING);
$expected = ['pages' => 53, 'ajax' => 83];
$expectedPhp = 333; // Count reconciled with the 05/11/2026 Git tree.
if ($checked !== $expectedPhp) $violations[] = 'APP_PHP_COUNT_DRIFT:' . $checked;
$pass = $violations === [] && $controllers === $expected;
echo json_encode([
    'audit' => 'INTRA_CANONICAL_PRIVATE_INCLUDES_V2',
    'status' => $pass ? 'STATIC_PRIVATE_INCLUDES_PRESENT' : 'NO_GO_PRIVATE_INCLUDES',
    'app_php_scanned' => $checked,
    'app_php_expected' => $expectedPhp,
    'controllers_checked' => $controllers,
    'violations' => $violations,
    'http_and_runtime_verified' => false,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($pass ? 0 : 2);
