<?php
declare(strict_types=1);

/**
 * Explicit WEB-DEV auto_prepend_file template, PHP 8.2+.
 * Deploy as htdocs/private/config/web-runtime-bootstrap.php; never include from
 * application/PAY code. Only the fixed sibling runtime-secrets.ini is read.
 */
(static function (): void {
    if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true)
        && !isset($_SERVER['HTTP_HOST']) && !isset($_SERVER['REQUEST_METHOD'])
        && empty($_SERVER['DOCUMENT_ROOT'])) {
        return;
    }
    $fail = static function (string $reason): never {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        // A bounded, non-secret diagnostic code; never log or print INI data.
        header('X-Prisma-Runtime-Error: WEB_RUNTIME_' . $reason);
        exit('El servei no està disponible temporalment.');
    };
    $host = is_string($_SERVER['HTTP_HOST'] ?? null) ? strtolower($_SERVER['HTTP_HOST']) : '';
    if (!in_array($host, ['web-dev.prisma.cat', 'web-dev.prisma.cat:443'], true)
        || !is_string($_SERVER['REQUEST_METHOD'] ?? null)
        || !is_string($_SERVER['DOCUMENT_ROOT'] ?? null)) {
        $fail('HTTP_CONTEXT_INVALID');
    }

    $config = __DIR__;
    $private = dirname($config);
    $root = dirname($private);
    $public = $root . DIRECTORY_SEPARATOR . 'public';
    if (basename(__FILE__) !== 'web-runtime-bootstrap.php'
        || basename($config) !== 'config' || basename($private) !== 'private'
        || basename($root) !== 'htdocs') {
        $fail('LAYOUT_INVALID');
    }
    // Exact canonical paths reject symlinks in any parent, including a vhost
    // that still exposes htdocs/ and would expose the private configuration.
    foreach ([$root, $public, $private, $config] as $directory) {
        clearstatcache(true, $directory);
        $mode = @fileperms($directory);
        if (realpath($directory) !== $directory || !is_dir($directory)
            || is_link($directory) || $mode === false || ($mode & 0022) !== 0) {
            $fail('PRIVATE_PATH_UNSAFE');
        }
    }
    $documentRoot = rtrim($_SERVER['DOCUMENT_ROOT'], DIRECTORY_SEPARATOR);
    if ($documentRoot !== $public || realpath($documentRoot) !== $public) {
        $fail('DOCUMENT_ROOT_INVALID');
    }
    $safeFile = static function (string $path, int $unsafeMask) use ($fail): array {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || !is_file($path) || is_link($path)
            || realpath($path) !== $path || ($stat['mode'] & $unsafeMask) !== 0
            || $stat['nlink'] !== 1) {
            $fail('PRIVATE_FILE_UNSAFE');
        }
        return $stat;
    };
    $safeFile(__FILE__, 0022);
    $file = $config . DIRECTORY_SEPARATOR . 'runtime-secrets.ini';
    $stat = $safeFile($file, 0077);
    if ($stat['size'] < 1 || $stat['size'] > 32768) $fail('INI_INVALID');
    $handle = @fopen($file, 'rb');
    if ($handle === false) $fail('INI_UNREADABLE');
    try {
        $opened = fstat($handle);
        if ($opened === false || $opened['ino'] !== $stat['ino'] || $opened['dev'] !== $stat['dev']
            || ($opened['mode'] & 0170000) !== 0100000 || ($opened['mode'] & 0077) !== 0
            || $opened['nlink'] !== 1) {
            $fail('PRIVATE_FILE_UNSAFE');
        }
        $raw = stream_get_contents($handle, 32769);
    } finally { fclose($handle); }
    if (!is_string($raw) || strlen($raw) > 32768 || str_contains($raw, "\0")) $fail('INI_INVALID');
    $allowed = ['SIF_ENV', 'WEB_DB_HOST', 'WEB_DB_PORT', 'WEB_DB_NAME',
        'WEB_DB_USER', 'WEB_DB_PASSWORD', 'WEB_DEV_PREFLIGHT_TOKEN'];
    // A small, strict one-line INI contract rejects sections, duplicate keys,
    // arrays before PHP's parser can silently fold them. RAW preserves secrets.
    $seen = [];
    foreach (preg_split('/\r\n|\n|\r/', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, ';') || str_starts_with($line, '#')) continue;
        if (preg_match('/^([A-Z][A-Z0-9_]*)\s*=/', $line, $match) !== 1
            || !in_array($match[1], $allowed, true) || isset($seen[$match[1]])) {
            $fail('INI_KEYS_INVALID');
        }
        $seen[$match[1]] = true;
    }
    $ini = @parse_ini_string($raw, false, INI_SCANNER_RAW);
    if (!is_array($ini) || array_diff(array_keys($ini), $allowed) !== []) $fail('INI_INVALID');
    $effective = [];
    $missing = [];
    foreach ($allowed as $key) {
        if (isset($ini[$key]) && !is_string($ini[$key])) $fail('INI_INVALID');
        $existing = getenv($key);
        if ($existing !== false) {
            $effective[$key] = $existing;
        } else {
            $effective[$key] = $ini[$key] ?? ($key === 'WEB_DB_PORT' ? '3306' : null);
            $missing[] = $key;
        }
        if (!is_string($effective[$key]) || str_contains($effective[$key], "\0")) $fail('CONFIGURATION_INVALID');
    }
    if ($effective['SIF_ENV'] !== 'development' || $effective['WEB_DB_NAME'] !== 'web_dev') {
        $fail('ENVIRONMENT_INVALID');
    }
    foreach ($effective as $value) {
        if (in_array($value, ['<MYSQL_HOST_WEB_DEV>', '<MYSQL_USER_WEB_DEV>', '<MYSQL_PASSWORD_WEB_DEV>',
            '<GENERAR_TOKEN_PRIVAT_32_A_256_CARACTERS>'], true)) {
            $fail('CONFIGURATION_INVALID');
        }
    }
    if (preg_match('/^[A-Za-z0-9_.:\[\]-]{1,255}$/D', $effective['WEB_DB_HOST']) !== 1
        || preg_match('/^[0-9]{1,5}$/D', $effective['WEB_DB_PORT']) !== 1
        || (int) $effective['WEB_DB_PORT'] < 1 || (int) $effective['WEB_DB_PORT'] > 65535
        || trim($effective['WEB_DB_USER']) === '' || strlen($effective['WEB_DB_USER']) > 128
        || strpbrk($effective['WEB_DB_USER'], "\r\n") !== false
        || $effective['WEB_DB_PASSWORD'] === '' || strlen($effective['WEB_DB_PASSWORD']) > 4096
        || preg_match('/^[\x21-\x7e]{32,256}$/D', $effective['WEB_DEV_PREFLIGHT_TOKEN']) !== 1) {
        $fail('CONFIGURATION_INVALID');
    }
    // The complete effective configuration is valid before the first mutation.
    // Existing process values, including deliberately empty values, always win.
    foreach ($missing as $key) {
        if (!putenv($key . '=' . $effective[$key])) {
            foreach ($missing as $rollback) putenv($rollback);
            $fail('ENVIRONMENT_IMPORT_FAILED');
        }
    }
})();
