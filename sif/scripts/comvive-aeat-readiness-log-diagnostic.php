<?php

declare(strict_types=1);

/**
 * PAY-DEV Comvive CLI diagnostic: why AEAT readiness private reports
 * are missing or not refreshed. No database, network, secrets, SMTP or AEAT.
 *
 * This is NOT the AEAT preflight. It never claims ready_to_send and never
 * creates the normal preflight/cron result files.
 *
 * Diagnostic report: private/logs/aeat-readiness-log-probe-last.json
 * stdout always emits redacted JSON even when private writes fail.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
    } else {
        fwrite(STDERR, "AEAT_LOG_PROBE_CLI_NO_ARGUMENTS_ONLY\n");
    }
    exit(1);
}

$root = dirname(__DIR__);
$private = $root . '/private';
$directory = $private . '/logs';
$target = $directory . '/aeat-readiness-log-probe-last.json';
$report = [
    'diagnostic_version' => 'AEAT_READINESS_LOG_PROBE_V1',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'mode' => 'DIAGNOSTIC_ONLY',
    'technical_ready' => null, // This log probe does not evaluate technical fiscal readiness.
    'aeat_send_enabled' => null,
    'ready_to_send' => false,
    'ok' => false,
    'status' => 'CHECKING',
    'checks' => [
        'cli' => true,
        'runtime_config_loaded' => false,
        'dev_environment' => false,
        'aeat_test_mode' => false,
        'readiness_wrapper_readable' =>
            is_readable($root . '/scripts/comvive-postpayment-aeat-readiness.php'),
        'canonical_preflight_readable' =>
            is_readable($root . '/scripts/preflight-aeat-worker.php'),
        'aeat_operational_inspector_readable' =>
            is_readable($root . '/src/Database/AeatOperationalReadinessInspector.php'),
        'private_dir_exists' => is_dir($private),
        'private_dir_not_symlink' => !is_link($private),
        'private_dir_canonical' => is_dir($private) && realpath($private) === $private,
        'logs_dir_exists' => is_dir($directory),
        'logs_dir_writable' => false,
        'readiness_report_exists' =>
            is_file($directory . '/postpayment-aeat-readiness-last.json'),
        'preflight_report_exists' =>
            is_file($directory . '/aeat-preflight-last.json'),
        'probe_saved' => false,
    ],
];

// Configuration and private runtime loader warnings can reveal filesystem
// paths by default. Convert them into a fixed diagnostic failure instead.
set_error_handler(static function (int $severity): never {
    throw new RuntimeException('AEAT_LOG_PROBE_RUNTIME_BOOTSTRAP_FAILED', 0);
});
try {
    $config = require $root . '/config/sif.php';
    $report['checks']['runtime_config_loaded'] = is_array($config);
    $report['aeat_send_enabled'] = is_bool($config['aeat']['send_enabled'] ?? null)
        ? $config['aeat']['send_enabled'] : null;
    $report['checks']['dev_environment'] = is_array($config)
        && ($config['env'] ?? null) === 'development'
        && getenv('SIF_ENV') === 'development';
    $report['checks']['aeat_test_mode'] = is_array($config)
        && ($config['aeat']['mode'] ?? null) === 'test';
} catch (Throwable) {
    $report['status'] = 'RUNTIME_CONFIG_UNAVAILABLE';
} finally {
    restore_error_handler();
}

if (!$report['checks']['dev_environment']) {
    $report['status'] = $report['status'] === 'CHECKING'
        ? 'NOT_DEV_ENVIRONMENT' : $report['status'];
} elseif (!$report['checks']['private_dir_exists']
    || !$report['checks']['private_dir_not_symlink']
    || !$report['checks']['private_dir_canonical']) {
    $report['status'] = 'PRIVATE_ROOT_UNAVAILABLE_OR_NONCANONICAL';
} else {
    if (!is_dir($directory)) {
        // The standard recorder also creates this directory in DEV.
        @mkdir($directory, 0700);
    }
    $report['checks']['logs_dir_exists'] = is_dir($directory);
    $report['checks']['logs_dir_writable'] = is_dir($directory)
        && !is_link($directory)
        && realpath($directory) === $directory
        && is_writable($directory);
    if (!$report['checks']['logs_dir_writable']) {
        $report['status'] = 'PRIVATE_LOG_DIRECTORY_UNAVAILABLE';
    } elseif (is_link($target) || (file_exists($target) && !is_file($target))) {
        $report['status'] = 'PROBE_TARGET_UNSAFE';
    } else {
        try {
            $requiredSourcesPresent = $report['checks']['readiness_wrapper_readable']
                && $report['checks']['canonical_preflight_readable']
                && $report['checks']['aeat_operational_inspector_readable'];
            $report['status'] = !$report['checks']['aeat_test_mode']
                ? 'AEAT_MODE_NOT_TEST'
                : ($requiredSourcesPresent
                    ? 'LOG_WRITE_PROBE_OK' : 'REQUIRED_AEAT_SCRIPT_MISSING');
            $report['ok'] = $report['checks']['aeat_test_mode']
                && $requiredSourcesPresent;
            $report['checks']['probe_saved'] = true;

            $bytes = json_encode($report, JSON_THROW_ON_ERROR
                | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            $temporary = $directory . '/.aeat-log-probe-' . bin2hex(random_bytes(8));
            $written = false;
            try {
                $handle = @fopen($temporary, 'x');
                if ($handle !== false) {
                    try {
                        if (@chmod($temporary, 0600)) {
                            $offset = 0;
                            while ($offset < strlen($bytes)) {
                                $count = @fwrite($handle, substr($bytes, $offset));
                                if (!is_int($count) || $count < 1) {
                                    break;
                                }
                                $offset += $count;
                            }
                            $written = $offset === strlen($bytes) && @fflush($handle);
                        }
                    } finally {
                        fclose($handle);
                    }
                }
                $written = $written && @rename($temporary, $target);
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
            if (!$written) {
                $report['checks']['probe_saved'] = false;
                $report['ok'] = false;
                $report['status'] = 'PRIVATE_LOG_WRITE_FAILED';
            }
        } catch (Throwable) {
            $report['checks']['probe_saved'] = false;
            $report['ok'] = false;
            $report['status'] = 'PRIVATE_LOG_WRITE_FAILED';
        }
    }
}

echo json_encode($report, JSON_THROW_ON_ERROR
    | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
if (!$report['checks']['probe_saved']) {
    fwrite(STDERR, 'AEAT_READINESS_LOG_PROBE_' . $report['status'] . "\n");
}
exit($report['ok'] ? 0 : 1);
