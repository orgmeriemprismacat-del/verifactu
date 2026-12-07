<?php

declare(strict_types=1);

/**
 * PAY-DEV, no-argument Comvive CLI. READ ONLY.
 * Result: private/logs/uc023-operation-date-last.json (no PII, no secrets).
 * No web route, DDL/DML, fiscal issuance, Redsys capture, email or AEAT call.
 */
// Comvive can disable register_argc_argv for parameterless PHP CLI tasks.
// Only reject observable extra arguments; absent argv/argc is not an option.
$cliArgv = $argv ?? ($_SERVER['argv'] ?? null);
$cliArgc = $argc ?? ($_SERVER['argc'] ?? null);
if (PHP_SAPI !== 'cli'
    || ($cliArgv !== null && (!is_array($cliArgv) || count($cliArgv) > 1))
    || ($cliArgc !== null && (!is_int($cliArgc) || $cliArgc > 1))) {
    exit(2);
}

$root = dirname(__DIR__);
$report = [
    'version' => 'UC023_OPERATION_DATE_DEV_V1',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'environment' => 'development',
    'mode' => 'READ_ONLY',
    'status' => 'REVIEW_REQUIRED',
    'ok' => false,
    'e2e_verified' => false,
    'safe_to_merge_from_this_report_alone' => false,
    'stage' => 'CONFIG',
];

try {
    // This include loads private/config/runtime-secrets.ini before SIF_ENV
    // can be trusted. The Comvive task has no CLI parameters and may start
    // with an empty process environment; other PAY workers follow this order.
    $config = require $root . '/config/sif.php';
    $report['stage'] = 'ENVIRONMENT';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('UC023_DEV_ONLY');
    }
    require_once $root . '/src/autoload.php';
    $report['stage'] = 'DATABASE';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    if ($db->inTransaction() || (string) $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException('DATABASE_NOT_SIF_DEV');
    }

    $report['stage'] = 'SNAPSHOT';
    $inspection = (new \Prisma\Sif\Service\FiscalOperationDateReadinessInspector())->inspect($db);
    $report['inspection'] = $inspection;
    $report['ok'] = ($inspection['snapshot_consistent'] ?? false) === true
        && ($inspection['has_dated_sample'] ?? false) === true;
    $report['status'] = $report['ok'] ? 'SNAPSHOT_CONSISTENT_REVIEW_REQUIRED'
        : 'REVIEW_REQUIRED';
    $report['stage'] = 'DONE';
} catch (\Throwable $error) {
    // Never write exception text, SQL, credentials or affected invoice IDs.
    $report['error_code'] = match ($report['stage']) {
        'CONFIG' => 'DEV_CONFIG_BOOTSTRAP_UNAVAILABLE',
        'ENVIRONMENT' => 'DEV_ENVIRONMENT_NOT_DEVELOPMENT',
        'DATABASE' => 'DEV_DATABASE_UNAVAILABLE',
        default => 'READ_ONLY_RECONCILIATION_UNAVAILABLE',
    };
    $report['ok'] = false;
}

$saved = false;
$tmp = null;
try {
    $private = $root . '/private';
    $directory = $private . '/logs';
    $destination = $directory . '/uc023-operation-date-last.json';
    if (is_dir($private) && !is_link($private) && realpath($private) === $private) {
        if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
            throw new RuntimeException('PRIVATE_LOG_DIR');
        }
        if (is_link($directory) || realpath($directory) !== $directory
            || is_link($destination)) {
            throw new RuntimeException('UNSAFE_LOG_PATH');
        }
        $tmp = $directory . '/.uc023-readonly-' . bin2hex(random_bytes(8));
        $data = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $handle = @fopen($tmp, 'x');
        if ($handle === false) {
            throw new RuntimeException('CANNOT_OPEN_LOG');
        }
        try {
            if (!@chmod($tmp, 0600)) {
                throw new RuntimeException('CANNOT_SECURE_LOG');
            }
            $offset = 0;
            while ($offset < strlen($data)) {
                $written = fwrite($handle, substr($data, $offset));
                if ($written === false || $written < 1) {
                    throw new RuntimeException('CANNOT_WRITE_LOG');
                }
                $offset += $written;
            }
            if (!fflush($handle)) {
                throw new RuntimeException('CANNOT_FLUSH_LOG');
            }
        } finally {
            fclose($handle);
        }
        $saved = @rename($tmp, $destination);
    }
} catch (\Throwable) {
    $saved = false;
} finally {
    if ($tmp !== null && is_file($tmp)) {
        @unlink($tmp);
    }
}
// stdout reveals only status and never invoice/customer data.
echo $saved ? "UC023_READONLY_REPORT_SAVED\n" : "UC023_READONLY_REPORT_NOT_SAVED\n";
exit($saved && $report['ok'] ? 0 : 1);
