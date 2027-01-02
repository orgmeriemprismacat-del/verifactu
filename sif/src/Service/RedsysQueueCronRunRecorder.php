<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/CronLogFileNamer.php';

/**
 * Private, bounded audit heartbeat for the permanent Comvive Redsys worker.
 *
 * It records that RUN was actually started, then captures the existing CLI
 * worker's JSON result at shutdown (the worker calls exit() itself). It never
 * records signed callbacks, DS_ORDER, customer data, raw exceptions or stdout.
 * No invoice/payment writes, queue mutations or scheduler actions.
 */
final class RedsysQueueCronRunRecorder
{
    private const FILE = 'redsys-worker-last.json';
    private const COUNTERS = ['claimed', 'processed', 'retried', 'incidents', 'jasom_not_staged'];
    private const STAGES = [
        'BOOTSTRAP', 'SIF_CONFIGURATION', 'SIF_DATABASE', 'WEB_DATABASE',
        'WORKER_SETUP', 'WORKER_SETUP_INVOICE', 'WORKER_SETUP_HANDLERS',
        'WORKER_SETUP_UC047_WRITER', 'WORKER_SETUP_HISTORICAL_SCHEMA', 'WORKER_SETUP_PROCESSOR',
        'WORKER_SETUP_RUNNER', 'CLAIM_OR_PROCESS',
    ];
    private const SETUP_ERRORS = [
        'ARGUMENT_COUNT', 'TYPE_ERROR', 'PARSE_ERROR', 'COMPILE_ERROR',
        'PHP_ERROR', 'PDO_ERROR', 'RUNTIME_ERROR', 'INVALID_ARGUMENT', 'OTHER',
    ];

    /** Record that RUN was requested but the explicit enable flag is OFF. */
    public static function blocked(string $root, string $environment = 'development'): bool
    {
        if (!in_array($environment, ['development', 'preproduction', 'production'], true)) return false;
        try {
            $at = gmdate('Y-m-d\TH:i:s\Z');
            return self::write($root, [
                'started_at_utc' => $at,
                'finished_at_utc' => $at,
                'environment' => $environment,
                'mode' => 'RUN',
                'status' => 'BLOCKED',
                'ok' => false,
                'error_code' => 'REDSYS_CRON_DISABLED',
            ]);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Exclusive bootstrap heartbeat: does not replace a completed RUN or PREFLIGHT. */
    public static function bootstrap(string $root, string $environment, string $mode, string $code): bool
    {
        $allowed = [
            'REDSYS_CRON_CONFIG_UNAVAILABLE', 'CRON_ENVIRONMENT_MISMATCH',
            'CRON_TRANSITIONAL_FLAGS_REQUIRED', 'REDSYS_CRON_DATABASE_MISMATCH',
            'CRON_WEB_READER_CONTEXT','CRON_WEB_READER_CONFIG','CRON_WEB_READER_CONNECTION','CRON_WEB_READER_READ_ONLY',
            'REDSYS_CRON_DISABLED', 'REDSYS_CRON_MODE_INVALID',
            'REDSYS_CRON_ENABLE_FLAG_DISABLED', 'REDSYS_CRON_PRODUCTION_WORKER_DISABLED',
            'REDSYS_CRON_WORKER_UNAVAILABLE', 'REDSYS_CRON_WORKER_ID_UNAVAILABLE',
            'REDSYS_CRON_RUN_RECORDER_UNAVAILABLE', 'REDSYS_CRON_RUN_RECORD_UNAVAILABLE',
            'REDSYS_CRON_PREFLIGHT_UNAVAILABLE', 'REDSYS_CRON_BOOTSTRAP_READY',
        ];
        if (!in_array($code, $allowed, true)) return false;
        $at = gmdate('Y-m-d\TH:i:s\Z');
        $ready = $code === 'REDSYS_CRON_BOOTSTRAP_READY';
        try {
            return self::write($root, [
                'started_at_utc' => $at, 'finished_at_utc' => $at,
                'environment' => in_array($environment, ['development','preproduction','production'], true)
                    ? $environment : 'unknown',
                'mode' => in_array($mode, ['RUN','PREFLIGHT'], true) ? $mode : 'UNKNOWN',
                'status' => $ready ? 'SUCCEEDED' : 'BLOCKED',
                'ok' => $ready, 'error_code' => $code,
            ], 'bootstrap');
        } catch (\Throwable) { return false; }
    }

    public static function start(string $root, string $environment = 'development'): bool
    {
        if (!in_array($environment, ['development', 'preproduction', 'production'], true)) return false;
        $startedAt = gmdate('Y-m-d\TH:i:s\Z');
        try {
            $started = [
                'started_at_utc' => $startedAt,
                'finished_at_utc' => null,
                'environment' => $environment,
                'mode' => 'RUN',
                'status' => 'STARTED',
                'ok' => null,
            ];
            if (!self::write($root, $started)) {
                return false;
            }

            // The canonical worker uses exit(0/1). Any code placed after
            // require would not run. Register before delegating instead.
            ob_start();
            register_shutdown_function(static function () use ($root, $startedAt, $environment): void {
                try {
                    $raw = ob_get_contents();
                    $report = self::classify(is_string($raw) ? $raw : '', $startedAt, $environment);
                    if (!self::write($root, $report)) {
                        fwrite(STDERR, "REDSYS_CRON_RUN_RESULT_WRITE_FAILED\n");
                    }
                } catch (\Throwable) {
                    fwrite(STDERR, "REDSYS_CRON_RUN_RESULT_WRITE_FAILED\n");
                }
                // Do not consume or modify worker STDOUT/exit code.
            });
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private static function classify(string $stdout, string $startedAt, string $environment): array
    {
        $report = [
            'started_at_utc' => $startedAt,
            'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'environment' => $environment,
            'mode' => 'RUN',
            'status' => 'FAILED',
            'ok' => false,
            'error_code' => 'REDSYS_WORKER_NO_VALID_RESULT',
        ];
        if (strlen($stdout) > 65536) {
            return $report;
        }
        $parsed = json_decode(trim($stdout), true);
        if (!is_array($parsed) || !is_bool($parsed['ok'] ?? null)) {
            return $report;
        }

        if ($parsed['ok'] === false) {
            $report['error_code'] = 'REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED';
            $stage = $parsed['stage'] ?? null;
            if (is_string($stage) && in_array($stage, self::STAGES, true)) {
                $report['stage'] = $stage;
                // Whitelist only diagnostic metadata from a known setup stage.
                // Never store arbitrary exception messages or full paths.
                if (str_starts_with($stage, 'WORKER_SETUP')) {
                    if ($stage === 'WORKER_SETUP_UC047_WRITER'
                        && is_array($parsed['setup_writer_failed_checks'] ?? null)) {
                        $safe = [];
                        foreach (\Prisma\Sif\Database\RedsysProductionWriters::diagnosticKeys() as $key) {
                            if (in_array($key, $parsed['setup_writer_failed_checks'], true)) $safe[] = $key;
                        }
                        $report['setup_writer_failed_checks'] = $safe;
                    }
                    if ($stage === 'WORKER_SETUP_HISTORICAL_SCHEMA'
                        && is_array($parsed['setup_historical_failed_checks'] ?? null)) {
                        $safe = [];
                        foreach (\Prisma\Sif\Database\HistoricalFiscalSchemaPreflight::diagnosticKeys() as $key) {
                            if (in_array($key, $parsed['setup_historical_failed_checks'], true)) $safe[] = $key;
                        }
                        $report['setup_historical_failed_checks'] = $safe;
                    }
                    $kind = $parsed['setup_error_kind'] ?? null;
                    if (is_string($kind) && in_array($kind, self::SETUP_ERRORS, true)) {
                        $report['setup_error_kind'] = $kind;
                    }
                    $version = $parsed['setup_php_version'] ?? null;
                    if (is_string($version)
                        && preg_match('/^[0-9]{1,2}\\.[0-9]{1,2}\\.[0-9]{1,2}$/D', $version) === 1) {
                        $report['setup_php_version'] = $version;
                    }
                    $file = $parsed['setup_source_file'] ?? null;
                    $line = $parsed['setup_source_line'] ?? null;
                    if (is_string($file)
                        && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,99}\\.php$/D', $file) === 1
                        && is_int($line) && $line > 0 && $line < 100000) {
                        $report['setup_source_file'] = $file;
                        $report['setup_source_line'] = $line;
                        $blob = $parsed['setup_source_blob_sha'] ?? null;
                        if (is_string($blob)
                            && preg_match('/^[a-f0-9]{40}$/D', $blob) === 1) {
                            $report['setup_source_blob_sha'] = $blob;
                        }
                    }
                }
            }
            return $report;
        }

        $counts = [];
        foreach (self::COUNTERS as $key) {
            $value = $parsed[$key] ?? null;
            if (!is_int($value) || $value < 0 || $value > 100) {
                return $report;
            }
            $counts[$key] = $value;
        }
        if ($counts['processed'] + $counts['retried'] + $counts['incidents'] !== $counts['claimed']) {
            return $report;
        }
        unset($report['error_code']);
        $report['status'] = 'SUCCEEDED';
        $report['ok'] = true;
        $report['counts'] = $counts;
        return $report;
    }

    /** @param array<string, mixed> $report */
    private static function write(string $root, array $report, string $variant = 'run'): bool
    {
        $realRoot = realpath($root);
        if (!is_string($realRoot) || $realRoot === '') {
            return false;
        }
        $private = $realRoot . '/private';
        if (!is_dir($private) || is_link($private) || realpath($private) !== $private) {
            return false;
        }
        $directory = $private . '/logs';
        if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
            return false;
        }
        if (is_link($directory) || realpath($directory) !== $directory) {
            return false;
        }
        $name = CronLogFileNamer::forAlias(
            $realRoot, 'pagaments-redsys-processar-cua',
            $variant === 'bootstrap' ? 'redsys-bootstrap-last.json' : self::FILE, $variant
        );
        $path = $directory . '/' . $name;
        if (is_link($path)) {
            return false;
        }

        $json = json_encode(
            $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";
        $temp = $directory . '/.redsys-worker-' . bin2hex(random_bytes(8)) . '.tmp';
        $file = @fopen($temp, 'x');
        if ($file === false) {
            return false;
        }
        try {
            if (!@chmod($temp, 0600)) {
                return false;
            }
            $written = 0;
            while ($written < strlen($json)) {
                $n = @fwrite($file, substr($json, $written));
                if ($n === false || $n === 0) {
                    return false;
                }
                $written += $n;
            }
            if (!@fflush($file)) {
                return false;
            }
            fclose($file);
            $file = null;
            return @rename($temp, $path);
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
