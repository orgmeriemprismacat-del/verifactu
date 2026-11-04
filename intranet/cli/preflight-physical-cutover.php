<?php
declare(strict_types=1);

/**
 * Read-only offline preflight for the INTRANET-DEV public/private migration.
 * Run only on a complete checkout with PHP 8.4 CLI. Does NOT approve deployment.
 * Never accesses a database, network, secrets, or the production application.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$requiredDirectories = ['public', 'app', 'templates', 'config', 'database', 'cli', 'tests'];
$lintDirectories = ['public', 'app', 'templates', 'config', 'database', 'cli',
    'tests', 'tools', 'scripts', 'ajax', 'inc', 'uc130', 'legacy-idpag'];
$offlineChecks = [
    'tests/test-physical-private-root.php',
    'tests/test-direct-public-page-gateways.php',
    'tests/test-direct-public-ajax-gateways.php',
    'tests/test-private-canonical-includes.php',
    'tests/test-private-template-dependencies.php',
    'tests/test-dev-explicit-rewrites.php',
    'tests/test-dev-url-boundary.php',
    'tests/test-public-http-boundary.php',
    'tests/test-private-page-relocation.php',
    'tools/audit-browser-assets.php',
    'cli/audit-private-compat-bridges.php',
    'cli/preflight-shared-intranet-host.php',
];

$problems = [];
if (PHP_VERSION_ID < 80400) $problems[] = 'PHP_8_4_REQUIRED';
foreach ($requiredDirectories as $folder) {
    if (!is_dir($root . '/' . $folder) || is_link($root . '/' . $folder)) {
        $problems[] = 'MISSING_OR_LINKED_DIRECTORY:' . $folder;
    }
}

$execute = static function (string $phpFile) use ($root): array {
    if (!function_exists('proc_open')) {
        return ['code' => 2, 'message' => 'PHP_PROC_OPEN_UNAVAILABLE'];
    }
    $pipes = [];
    $process = @proc_open([PHP_BINARY, $phpFile === '' ? '-v' : '-l', $phpFile], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes, $root);
    if (!is_resource($process)) {
        return ['code' => 2, 'message' => 'PHP_CLI_SUBPROCESS_UNAVAILABLE'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    return ['code' => $code, 'message' => trim((string) $stdout . "\n" . (string) $stderr)];
};

$runPhp = static function (array $arguments) use ($root): array {
    if (!function_exists('proc_open')) {
        return ['code' => 2, 'message' => 'PHP_PROC_OPEN_UNAVAILABLE'];
    }
    $pipes = [];
    $process = @proc_open(array_merge([PHP_BINARY], $arguments), [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes, $root);
    if (!is_resource($process)) {
        return ['code' => 2, 'message' => 'PHP_CLI_SUBPROCESS_UNAVAILABLE'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    return ['code' => $code, 'message' => trim((string) $stdout . "\n" . (string) $stderr)];
};

$files = glob($root . '/*.php') ?: [];
foreach ($lintDirectories as $folder) {
    $dir = $root . '/' . $folder;
    if (!is_dir($dir) || is_link($dir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $entry) {
        if ($entry->isFile() && strtolower($entry->getExtension()) === 'php') {
            $files[] = $entry->getPathname();
        }
    }
}
$files = array_values(array_unique($files));
sort($files, SORT_STRING);

$lintFailures = [];
foreach ($files as $file) {
    $relative = str_replace('\\', '/', substr($file, strlen($root) + 1));
    if (is_link($file) || !is_readable($file)) {
        $lintFailures[] = $relative . ':SYMLINK_OR_UNREADABLE';
        continue;
    }
    $result = $runPhp(['-l', $file]);
    if ($result['code'] !== 0) {
        $lintFailures[] = $relative . ':' . substr($result['message'], 0, 500);
    }
}

$checks = [];
foreach ($offlineChecks as $path) {
    if (!is_file($root . '/' . $path) || is_link($root . '/' . $path)) {
        $checks[$path] = ['code' => 2, 'summary' => 'MISSING_CHECK'];
        continue;
    }
    $result = $runPhp([$root . '/' . $path]);
    $checks[$path] = [
        'code' => $result['code'],
        'summary' => substr($result['message'], 0, 900),
    ];
}

$failedChecks = array_keys(array_filter($checks,
    static fn (array $check): bool => $check['code'] !== 0));
$staticOk = $problems === [] && $lintFailures === [] && $failedChecks === [];
echo json_encode([
    'audit' => 'INTRA_DEV_PHYSICAL_CUTOVER_OFFLINE_V1',
    'status' => $staticOk
        ? 'STATIC_PASS_SERVER_EVIDENCE_PENDING' : 'NO_GO_STATIC_PHYSICAL_CUTOVER',
    'php_cli' => PHP_VERSION,
    'php_files_linted' => count($files),
    'lint_failures' => array_slice($lintFailures, 0, 30),
    'lint_failures_count' => count($lintFailures),
    'missing_structure' => $problems,
    'offline_checks' => $checks,
    'failed_offline_checks' => $failedChecks,
    'safe_to_deploy' => false,
    'manual_acceptance_still_required' => [
        'Apache/Alias for shared DEV/PRE host and private DocumentRoot',
        'Comvive asset byte parity and missing JS endpoints',
        'PRISMA_INTRA_DEV_ACCESS_V2 private manifest SHA pins',
        'Authenticated login/home/logout and CSRF/ACL HTTP tests',
        'DEV/PRE session isolation and rollback plan',
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($staticOk ? 0 : 2);
