<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/CronLogFileNamer.php';

/**
 * Stores only a whitelisted, read-only summary of the UC-052 CLI preflight.
 * No raw output, credentials, bank payloads or filesystem error details.
 */
final class RedsysPreflightResultRecorder
{
    public static function captureOnShutdown(string $applicationRoot, string $environment = 'development'): void
    {
        ob_start();
        // The canonical preflight terminates with exit(0/1), so its result
        // must be captured after include/exit, not by code placed afterwards.
        register_shutdown_function(static function () use ($applicationRoot, $environment): void {
            $raw = ob_get_contents();
            try {
                if (!self::save($applicationRoot, is_string($raw) ? $raw : '', $environment)) {
                    fwrite(STDERR, "REDSYS_PREFLIGHT_RESULT_WRITE_FAILED\n");
                }
            } catch (\Throwable) {
                fwrite(STDERR, "REDSYS_PREFLIGHT_RESULT_WRITE_FAILED\n");
            }
            // PHP flushes the original preflight output unchanged at shutdown.
        });
    }

    public static function save(string $applicationRoot, string $stdout, string $environment = 'development'): bool
    {
        if (!in_array($environment, ['development', 'preproduction', 'production'], true)) return false;
        $root = realpath($applicationRoot);
        if (!is_string($root) || $root === '') {
            return false;
        }
        $private = $root . '/private';
        if (is_link($private) || !is_dir($private) || realpath($private) !== $private) {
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
            $root, 'pagaments-redsys-processar-cua',
            'redsys-preflight-last.json', 'preflight'
        );
        $target = $directory . '/' . $name;
        if (is_link($target)) {
            return false;
        }
        $contents = json_encode(
            self::safeResult($stdout, $environment),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";

        $temporary = $directory . '/.redsys-preflight-' . bin2hex(random_bytes(8)) . '.tmp';
        $handle = @fopen($temporary, 'x');
        if ($handle === false) {
            return false;
        }
        try {
            if (!@chmod($temporary, 0600)) {
                return false;
            }
            $written = 0;
            $length = strlen($contents);
            while ($written < $length) {
                $step = @fwrite($handle, substr($contents, $written));
                if ($step === false || $step === 0) {
                    return false;
                }
                $written += $step;
            }
            if (!@fflush($handle)) {
                return false;
            }
            fclose($handle);
            $handle = null;
            // Rename in the same directory: readers see the old or new full
            // JSON, never a partially written preflight.
            return @rename($temporary, $target);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /** @return array<string, mixed> */
    private static function safeResult(string $stdout, string $environment): array
    {
        $result = [
            'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'ok' => false,
            'read_only' => true,
            'environment' => $environment,
            'checks' => new \stdClass(),
            'failed' => [],
            'errors' => new \stdClass(),
        ];
        if (strlen($stdout) > 65536) {
            $result['error'] = 'REDSYS_PREFLIGHT_OUTPUT_INVALID';
            return $result;
        }
        $data = json_decode(trim($stdout), true);
        if (!is_array($data) || !is_bool($data['ok'] ?? null)
            || ($data['read_only'] ?? null) !== true
            || ($data['environment'] ?? null) !== $environment
            || !is_array($data['checks'] ?? null)
            || !is_array($data['failed'] ?? [])
            || !is_array($data['errors'] ?? [])
        ) {
            $result['error'] = 'REDSYS_PREFLIGHT_OUTPUT_INVALID';
            return $result;
        }
        $checks = [];
        foreach ($data['checks'] as $key => $value) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,95}$/D', $key)
                || !is_bool($value) || count($checks) >= 100) {
                $result['error'] = 'REDSYS_PREFLIGHT_OUTPUT_INVALID';
                return $result;
            }
            $checks[$key] = $value;
        }
        $failed = [];
        foreach (($data['failed'] ?? []) as $name) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,95}$/D', $name)
                || count($failed) >= 100) {
                $result['error'] = 'REDSYS_PREFLIGHT_OUTPUT_INVALID';
                return $result;
            }
            $failed[] = $name;
        }
        $errors = [];
        foreach (($data['errors'] ?? []) as $key => $code) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,95}$/D', $key)
                || !is_string($code) || !preg_match('/^[A-Z][A-Z0-9_]{0,120}$/D', $code)
                || count($errors) >= 100) {
                $result['error'] = 'REDSYS_PREFLIGHT_OUTPUT_INVALID';
                return $result;
            }
            $errors[$key] = $code;
        }
        $result['ok'] = $data['ok'];
        $result['checks'] = $checks === [] ? new \stdClass() : $checks;
        $result['failed'] = $failed;
        $result['errors'] = $errors === [] ? new \stdClass() : $errors;
        if (isset($data['error']) && is_string($data['error'])
            && preg_match('/^[A-Z][A-Z0-9_]{0,120}$/D', $data['error'])) {
            $result['error'] = $data['error'];
        }
        return $result;
    }
}
