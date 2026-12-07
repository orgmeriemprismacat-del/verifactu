<?php
/**
 * PAY-DEV scheduled-task/bootstrap probe. No dependencies or credentials.
 * No network, database, invoice, AEAT, mail, queue or runtime INI loading.
 * Keep exclusively in <htdocs>/scripts/, outside public/.
 * Compatible with older PHP binaries to diagnose an incorrect cron PHP version.
 * Delete this temporary diagnostic after troubleshooting.
 */
// Plesk's PHP CLI task may inherit HTTP_HOST/REQUEST_METHOD/REMOTE_ADDR
// environment variables. They do NOT make a CLI process an HTTP request.
// Only reject a genuine HTTP execution context; never silently exit a cron
// before reporting its PHP version, SAPI and private-path readiness.
$isHttpRequest = PHP_SAPI !== 'cli'
    && isset($_SERVER['REQUEST_METHOD'], $_SERVER['SERVER_PROTOCOL'])
    && (isset($_SERVER['REMOTE_ADDR']) || isset($_SERVER['HTTP_HOST']));
if ($isHttpRequest) {
    if (function_exists('http_response_code')) {
        http_response_code(404);
    }
    exit(1);
}

$root = dirname(__DIR__);
$private = $root . '/private';
$logs = $private . '/logs';
$reportName = 'aeat-cron-bootstrap-last.json';
$sapi = PHP_SAPI === 'cli' ? 'CLI'
    : (PHP_SAPI === 'cgi-fcgi' ? 'CGI_FCGI' : 'OTHER');
$layout = basename(__DIR__) === 'scripts' && basename($root) === 'htdocs';
$privateUsable = is_dir($private) && !is_link($private)
    && realpath($private) === $private;
$requiredFiles = array(
    'sif_config' => is_file($root . '/config/sif.php'),
    'runtime_loader' => is_file($root . '/config/load-runtime-secrets.php'),
    'aeat_preflight' => is_file($root . '/scripts/preflight-aeat-worker.php'),
    'aeat_readiness' => is_file($root . '/scripts/comvive-postpayment-aeat-readiness.php'),
    'result_recorder' => is_file($root . '/src/Service/PostPaymentCronResultRecorder.php'),
);
$iniFile = $private . '/config/runtime-secrets.ini';
$report = array(
    'diagnostic_version' => 'AEAT_CRON_BOOTSTRAP_V1',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'read_only_business_data' => true,
    'sapi' => $sapi,
    'cli_http_environment_inherited' => PHP_SAPI === 'cli'
        && (isset($_SERVER['REQUEST_METHOD'])
            || isset($_SERVER['HTTP_HOST']) || isset($_SERVER['REMOTE_ADDR'])),
    'php_version' => PHP_VERSION,
    'php_82_or_later' => version_compare(PHP_VERSION, '8.2.0', '>='),
    'entrypoint_layout_valid' => $layout,
    'env_already_development' => getenv('SIF_ENV') === 'development',
    'runtime_ini_present' => is_file($iniFile),
    'runtime_ini_readable' => is_file($iniFile) && is_readable($iniFile),
    'private_directory_usable' => $privateUsable,
    'private_directory_writable' => $privateUsable && is_writable($private),
    'logs_directory_present' => is_dir($logs),
    'logs_directory_writable' => is_dir($logs) && is_writable($logs),
    'required_files' => $requiredFiles,
    'status' => 'BOOTSTRAP_CONTEXT_OK',
    'report_written_to' => 'NONE',
);
if (!$layout) {
    $report['status'] = 'UNEXPECTED_DEPLOYMENT_LAYOUT';
} elseif ($sapi !== 'CLI') {
    $report['status'] = 'SCHEDULED_TASK_NOT_CLI';
} elseif (!$report['php_82_or_later']) {
    $report['status'] = 'SCHEDULED_PHP_VERSION_TOO_OLD';
} elseif (in_array(false, $requiredFiles, true)) {
    $report['status'] = 'REQUIRED_DEPLOYMENT_FILE_MISSING';
} elseif (!$privateUsable) {
    $report['status'] = 'PRIVATE_DIRECTORY_UNUSABLE';
}

// Exactly one private write for diagnosis. No other side effects. If the
// logs subdirectory is unwritable, try one well-defined private-root fallback.
$write = function ($directory, $location) use (&$report, $reportName) {
    if (!is_dir($directory) || is_link($directory)
        || realpath($directory) !== $directory || !is_writable($directory)) {
        return false;
    }
    $target = $directory . '/' . $reportName;
    if (is_link($target)) {
        return false;
    }
    $nonce = function_exists('random_bytes') ? bin2hex(random_bytes(8))
        : str_replace('.', '', uniqid('', true));
    $tmp = $directory . '/.aeat-cron-probe-' . $nonce;
    $candidate = $report;
    $candidate['report_written_to'] = $location;
    $data = json_encode($candidate, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($data)) {
        return false;
    }
    $handle = @fopen($tmp, 'x');
    if ($handle === false) {
        return false;
    }
    $ok = false;
    try {
        if (@chmod($tmp, 0600)) {
            $offset = 0;
            $bytes = $data . "\n";
            while ($offset < strlen($bytes)) {
                $count = @fwrite($handle, substr($bytes, $offset));
                if (!is_int($count) || $count < 1) {
                    break;
                }
                $offset += $count;
            }
            $ok = $offset === strlen($bytes) && @fflush($handle);
        }
    } finally {
        fclose($handle);
    }
    if ($ok && @rename($tmp, $target)) {
        $report['report_written_to'] = $location;
        return true;
    }
    if (is_file($tmp)) {
        @unlink($tmp);
    }
    return false;
};

if ($privateUsable) {
    // Do not hide a directory-creation failure; fallback remains useful.
    if (!is_dir($logs)) {
        @mkdir($logs, 0700);
    }
    $report['logs_directory_present'] = is_dir($logs);
    $report['logs_directory_writable'] = is_dir($logs) && is_writable($logs);
    if (!$write($logs, 'PRIVATE_LOGS')) {
        $write($private, 'PRIVATE_ROOT');
    }
}
if ($report['report_written_to'] === 'NONE') {
    $report['status'] = 'REPORT_WRITE_UNAVAILABLE';
    // Plesk's execution output becomes the fallback evidence when all
    // private directories are unwritable; no path or runtime value is logged.
    if (defined('STDERR')) {
        fwrite(STDERR, "AEAT_CRON_PROBE_PRIVATE_WRITE_UNAVAILABLE\n");
    }
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
exit($report['status'] === 'BOOTSTRAP_CONTEXT_OK' && $report['report_written_to'] !== 'NONE' ? 0 : 1);
