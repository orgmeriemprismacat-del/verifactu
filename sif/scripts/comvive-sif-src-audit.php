<?php

declare(strict_types=1);

/**
 * Comvive no-argument, read-only audit of every deployed PAY/SIF src PHP file.
 * No bootstrap, PDO, SMTP, AEAT, HTTP, fiscal mutation or subprocess.
 * The private JSON contains bounded relative file paths and parse-error lines,
 * never source code, exception messages, recipients or credentials.
 */
$arguments = $argv ?? ($_SERVER['argv'] ?? null);
if (PHP_SAPI !== 'cli' || ($arguments !== null
    && (!is_array($arguments) || count($arguments) > 1))) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$sourceRoot = $root . '/src';
$reportPath = $root . '/private/logs/sif-src-audit-last.json';
$started = gmdate('Y-m-d\TH:i:s\Z');
$report = [
    'started_at_utc' => $started,
    'status' => 'STARTED',
    'scope' => 'SIF_SRC_PHP',
    'mode' => 'READ_ONLY',
    'php_version' => PHP_VERSION,
    // Exact main inventory on 2026-11-16. Higher counts remain valid.
    'minimum_expected_files' => 1109,
];

$persist = static function (array $data) use ($root, $reportPath): bool {
    $private = $root . '/private';
    $dir = $private . '/logs';
    if (!is_dir($private) || is_link($private) || realpath($private) !== $private) {
        return false;
    }
    if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) return false;
    if (is_link($dir) || realpath($dir) !== $dir || is_link($reportPath)) {
        return false;
    }
    $tmp = $dir . '/.sif-src-audit-' . bin2hex(random_bytes(8));
    try {
        $bytes = json_encode($data, JSON_PRETTY_PRINT
            | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $fh = @fopen($tmp, 'x');
        if ($fh === false) return false;
        try {
            if (!@chmod($tmp, 0600)) return false;
            $written = 0;
            while ($written < strlen($bytes)) {
                $n = @fwrite($fh, substr($bytes, $written));
                if ($n === false || $n === 0) return false;
                $written += $n;
            }
            if (!@fflush($fh)) return false;
        } finally {
            fclose($fh);
        }
        return @rename($tmp, $reportPath);
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
};

if (!$persist($report)) {
    fwrite(STDERR, "SIF_SRC_AUDIT_PRIVATE_REPORT_UNAVAILABLE\n");
    exit(1);
}

try {
    if (!is_dir($sourceRoot) || is_link($sourceRoot)
        || realpath($sourceRoot) !== $sourceRoot) {
        throw new RuntimeException('SIF src root not canonical');
    }

    $found = [];
    $dirs = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $item) {
        if (!str_ends_with($item->getFilename(), '.php')) continue;
        $absolute = $item->getPathname();
        $relative = str_replace('\\', '/', substr($absolute, strlen($sourceRoot) + 1));
        if (!is_string($relative)
            || strlen($relative) > 240
            || preg_match('#^(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+\.php$#D', $relative) !== 1
            || str_contains($relative, '..')) {
            throw new RuntimeException('Unsafe PHP inventory entry');
        }
        $found[$relative] = $absolute;
    }
    ksort($found, SORT_STRING);
    $issues = [];
    $issueCount = 0;
    $checked = 0;
    $bytesTotal = 0;
    $hash = hash_init('sha256');
    foreach ($found as $relative => $absolute) {
        $dir = str_contains($relative, '/') ? explode('/', $relative, 2)[0] : '(root)';
        $dirs[$dir] = ($dirs[$dir] ?? 0) + 1;
        $kind = null;
        $line = null;
        $data = null;
        if (is_link($absolute) || !is_file($absolute)) {
            $kind = 'INVALID_FILE_TYPE';
        } elseif (!is_readable($absolute)) {
            $kind = 'SOURCE_UNREADABLE';
        } else {
            $data = @file_get_contents($absolute);
            if (!is_string($data)) {
                $kind = 'SOURCE_UNREADABLE';
            } elseif (strlen($data) > 5242880) {
                $kind = 'SOURCE_OVERSIZED';
            } else {
                $bytesTotal += strlen($data);
                hash_update($hash, $relative . "\0" . hash('sha256', $data) . "\n");
                ++$checked;
                try {
                    // Missing PHP opening tags silently become inline HTML,
                    // which would otherwise report a false parse success.
                    if (!str_starts_with($data, '<?php')) {
                        $kind = 'PHP_OPEN_TAG_MISSING';
                    } else {
                        // Parsing does not execute application source.
                        token_get_all($data, TOKEN_PARSE);
                    }
                } catch (ParseError $error) {
                    $kind = 'PHP_SYNTAX_INVALID';
                    $line = max(1, (int) $error->getLine());
                } catch (Throwable) {
                    $kind = 'PHP_TOKENIZER_FAILED';
                }
            }
        }
        if ($kind !== null) {
            ++$issueCount;
            if (count($issues) < 150) {
                $entry = ['file' => 'src/' . $relative, 'error_code' => $kind];
                if ($line !== null) $entry['line'] = $line;
                $issues[] = $entry;
            }
        }
    }
    ksort($dirs, SORT_STRING);
    $total = count($found);
    $status = $issueCount > 0 ? 'ISSUES_FOUND'
        : ($total < $report['minimum_expected_files'] ? 'INCOMPLETE' : 'PASSED');
    $report += [
        'files_found' => $total,
        'files_checked' => $checked,
        'bytes_read' => $bytesTotal,
        'directories' => $dirs,
        'issues_total' => $issueCount,
        'issues' => $issues,
        'issues_truncated' => $issueCount > count($issues),
        'inventory_sha256' => $total === $checked ? hash_final($hash) : null,
    ];
    $report['status'] = $status;
} catch (Throwable) {
    $report['status'] = 'BLOCKED';
    $report['error_code'] = 'SIF_SRC_AUDIT_INVENTORY_FAILED';
} finally {
    $report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');
    if (!$persist($report)) {
        fwrite(STDERR, "SIF_SRC_AUDIT_PRIVATE_REPORT_WRITE_FAILED\n");
        exit(1);
    }
}
echo json_encode([
    'status' => $report['status'],
    'files_found' => $report['files_found'] ?? null,
    'files_checked' => $report['files_checked'] ?? null,
    'issues_total' => $report['issues_total'] ?? null,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($report['status'] === 'PASSED' ? 0 : 1);
