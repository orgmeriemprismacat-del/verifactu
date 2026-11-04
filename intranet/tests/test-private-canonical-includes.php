<?php
declare(strict_types=1);
/**
 * Read-only static gate for canonical PHP dependency locations.
 * Run on a complete checkout with PHP 8.4: php intranet/tests/test-private-canonical-includes.php
 * This does NOT prove that Apache, MySQL, sessions or business endpoints work.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$intranet = dirname(__DIR__);
$app = $intranet . '/app';
$violations = [];
$checked = 0;
foreach (['pages', 'ajax'] as $category) {
    $directory = $app . '/' . $category;
    if (!is_dir($directory) || is_link($directory)) {
        $violations[] = $category . ':CANONICAL_DIRECTORY_MISSING';
        continue;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $relative = substr($file->getPathname(), strlen($app) + 1);
        if ($file->isLink() || !$file->isReadable()) {
            $violations[] = $relative . ':SYMLINK_OR_UNREADABLE';
            continue;
        }
        $checked++;
        $lines = preg_split('/\r\n|\r|\n/', (string) file_get_contents($file->getPathname()));
        foreach ($lines as $index => $line) {
            if (!preg_match('/\b(?:require|include)(?:_once)?\b|\b(?:is_file|file_exists)\s*\(/', $line)) continue;
            // These direct names are canonical in app/, not the transitional intranet/ root.
            if (preg_match_all('~(?:\$root|\$intranetRoot|dirname\(__DIR__,\s*[23]\))\s*\.\s*[\x27\x22]/([A-Za-z][A-Za-z0-9_.-]*\.php)[\x27\x22]~', $line, $matches)) {
                foreach ($matches[1] as $name) {
                    if (is_file($app . '/' . $name)) {
                        $violations[] = $relative . ':' . ($index + 1) . ':LEGACY_ROOT_PHP_' . $name;
                    }
                }
            }
            // A dynamic class list must never be resolved against the former root.
            if (preg_match('~(?:\$root|dirname\(__DIR__,\s*[23]\))\s*\.\s*[\x27\x22]/[\x27\x22]\s*\.\s*\$class\s*\.\s*[\x27\x22]\.php[\x27\x22]~', $line)) {
                $violations[] = $relative . ':' . ($index + 1) . ':DYNAMIC_ROOT_CLASS_INCLUDE';
            }
        }
    }
}
$violations = array_values(array_unique($violations));
sort($violations, SORT_STRING);
echo json_encode([
    'audit' => 'INTRA_CANONICAL_PRIVATE_INCLUDES_V1',
    'status' => $violations === [] && $checked === 136 ? 'STATIC_PRIVATE_INCLUDES_PRESENT' : 'NO_GO_PRIVATE_INCLUDES',
    'php_controllers_checked' => $checked,
    'violations' => $violations,
    'http_and_runtime_verified' => false,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($violations === [] && $checked === 136 ? 0 : 2);
