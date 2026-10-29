<?php
declare(strict_types=1);

/**
 * Parse every PHP source in the already-staged WEB/PAY FTP bundle.
 * Offline, CLI-only and read-only. NEVER include/require staged PHP or use
 * DB, HTTP, SMTP, Redsys, AEAT, migration runners or application bootstraps.
 *
 * php sif/scripts/inspect-staged-php-syntax.php <bundle-directory>
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 2) {
    fwrite(STDERR, "STAGED_PHP_SYNTAX_USAGE_CLI_ONLY\n");
    exit(2);
}

$root = realpath($argv[1]);
if ($root === false || !is_dir($root)) {
    fwrite(STDERR, "STAGED_PHP_SYNTAX_INVALID_ROOT\n");
    exit(2);
}
$errors = [];
$unsafe = [];
$checked = 0;
$counts = ['web-dev' => 0, 'pay-dev' => 0];

foreach (['web-dev', 'pay-dev'] as $host) {
    $base = $root . DIRECTORY_SEPARATOR . $host . DIRECTORY_SEPARATOR . 'htdocs';
    if (!is_dir($base) || is_link($base)) {
        $unsafe[] = $host . '/htdocs is missing or symlinked';
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $file) {
        $name = $file->getPathname();
        if ($file->isLink()) {
            $unsafe[] = substr($name, strlen($root) + 1);
            continue;
        }
        if ($file->isDir()) {
            continue;
        }
        if (!$file->isFile()) {
            $unsafe[] = substr($name, strlen($root) + 1);
            continue;
        }
        if (strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $real = $file->getRealPath();
        if ($real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            $unsafe[] = substr($name, strlen($root) + 1);
            continue;
        }
        $relative = substr($real, strlen($root) + 1);
        $bytes = file_get_contents($real);
        if ($bytes === false) {
            $errors[] = ['file' => $relative, 'error' => 'UNREADABLE_PHP'];
            continue;
        }
        $checked++;
        $counts[$host]++;
        try {
            token_get_all($bytes, TOKEN_PARSE);
        } catch (ParseError $exception) {
            $errors[] = [
                'file' => $relative,
                'error' => 'PHP_PARSE_ERROR',
                'line' => $exception->getLine(),
            ];
        }
    }
}
$ok = !$errors && !$unsafe && $checked > 0 && $counts['web-dev'] > 0 && $counts['pay-dev'] > 0;
echo json_encode([
    'ok' => $ok,
    'php_syntax_complete' => $ok,
    'checked_php' => $checked,
    'counts_by_host' => $counts,
    'syntax_errors' => array_slice($errors, 0, 50),
    'unsafe_files' => array_slice($unsafe, 0, 50),
    'scope' => 'ALL_STAGED_PHP_PARSE_ONLY_NOT_APPLICATION_EXECUTION',
    'readyToActivate' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
exit($ok ? 0 : 1);
