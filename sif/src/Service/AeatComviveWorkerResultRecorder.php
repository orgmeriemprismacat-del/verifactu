<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/CronLogFileNamer.php';

/**
 * Non-DEV Comvive AEAT result journal. Never records XML, NIF, invoice data,
 * certificate paths, credentials, DS_ORDER, response bodies or release gates.
 * DEV keeps its already-operational PostPaymentCronResultRecorder / AEAT_TEST.
 */
final class AeatComviveWorkerResultRecorder
{
    private const FILE = 'postpayment-aeat-worker-last.json';

    public static function blocked(string $root, string $environment, string $mode, string $reason): bool
    {
        if (!self::validContext($environment, $mode)
            || preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reason) !== 1) {
            return false;
        }
        return self::store($root, [
            'started_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'environment' => $environment,
            'aeat_mode' => $mode,
            'status' => 'BLOCKED',
            'worker_result' => [
                'ok' => false,
                'reason' => $reason,
                'processed_job' => false,
            ],
        ]);
    }

    public static function arm(string $root, string $environment, string $mode): bool
    {
        if (!self::validContext($environment, $mode)) {
            return false;
        }
        $started = gmdate('Y-m-d\TH:i:s\Z');
        if (!self::store($root, [
            'started_at_utc' => $started,
            'environment' => $environment,
            'aeat_mode' => $mode,
            'status' => 'STARTED',
        ])) {
            return false;
        }

        // The canonical worker calls exit(). Shutdown capture is necessary
        // for both success and failures. Only whitelisted fields are stored.
        ob_start();
        register_shutdown_function(static function () use ($root, $environment, $mode, $started): void {
            $raw = ob_get_contents();
            if (ob_get_level() > 0) ob_end_clean();
            $payload = is_string($raw) && strlen($raw) <= 65536
                ? json_decode($raw, true) : null;
            $payload = is_array($payload) && !array_is_list($payload) ? $payload : [];
            $lastError = error_get_last();
            $fatal = is_array($lastError) && in_array(($lastError['type'] ?? null),
                [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
            $ok = ($payload['ok'] ?? null) === true && !$fatal;

            $result = [
                'ok' => $ok,
                'processed_job' => ($payload['processed'] ?? null) === true,
                'status' => 'UNKNOWN',
            ];
            $aeatStatus = $payload['aeat_status'] ?? null;
            if (is_string($aeatStatus)
                && in_array($aeatStatus, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
                $result['aeat_status'] = $aeatStatus;
                $result['status'] = 'AEAT_' . $aeatStatus;
            } elseif (is_string($payload['reason'] ?? null)
                && preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $payload['reason']) === 1) {
                $result['status'] = $payload['reason'];
            }
            if (isset($payload['attempts']) && is_int($payload['attempts'])
                && $payload['attempts'] >= 0) {
                $result['attempts'] = $payload['attempts'];
            }
            if (isset($payload['queue_id']) && is_int($payload['queue_id'])
                && $payload['queue_id'] > 0) {
                $result['queue_id'] = $payload['queue_id'];
            }
            $queueStatus = $payload['queue_status'] ?? null;
            if (is_string($queueStatus)
                && in_array($queueStatus, ['PENDING', 'RETRY', 'PROCESSING', 'REVIEW',
                    'SENT', 'DEAD_LETTER'], true)) {
                $result['queue_status'] = $queueStatus;
            }
            $result['requires_review'] = ($payload['requires_review'] ?? null) === true;
            foreach (['reason', 'stage'] as $field) {
                $value = $payload[$field] ?? null;
                if (is_string($value) && preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $value) === 1) {
                    $result[$field] = $value;
                }
            }
            $policy = $payload['schema_policy'] ?? null;
            if (is_string($policy)
                && in_array($policy, ['AEAT_OPERATIONAL_TEST',
                    'AEAT_OPERATIONAL_AND_DEPLOYMENT_AUDIT'], true)) {
                $result['schema_policy'] = $policy;
            }
            if ($payload === []) {
                $result['status'] = 'NO_MACHINE_RESULT';
                $result['reason'] = 'AEAT_WORKER_EXITED_BEFORE_RESULT';
            }

            if (!self::store($root, [
                'started_at_utc' => $started,
                'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
                'environment' => $environment,
                'aeat_mode' => $mode,
                // SUCCEEDED = CLI processed, NEVER fiscal ACCEPTED by itself.
                'status' => $ok ? 'SUCCEEDED' : 'BLOCKED_OR_FAILED',
                'worker_result' => $result,
            ])) {
                fwrite(STDERR, "AEAT_COMVIVE_PRIVATE_REPORT_WRITE_FAILED\n");
            }
            echo json_encode([
                'status' => $ok ? 'SUCCEEDED' : 'BLOCKED_OR_FAILED',
                'aeat_mode' => $mode,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
        });
        return true;
    }

    private static function validContext(string $environment, string $mode): bool
    {
        return in_array($environment, ['test', 'preproduction', 'production'], true)
            && $mode === ($environment === 'production' ? 'production' : 'test');
    }

    private static function store(string $root, array $report): bool
    {
        $private = $root . '/private';
        $directory = $private . '/logs';
        $name = CronLogFileNamer::forAlias(
            $root, 'factures-enviar-registres-aeat', self::FILE
        );
        $target = $directory . '/' . $name;
        if (!is_dir($private) || is_link($private) || realpath($private) !== $private) {
            return false;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700)
            && !is_dir($directory)) {
            return false;
        }
        if (is_link($directory) || realpath($directory) !== $directory || is_link($target)) {
            return false;
        }
        $tmp = $directory . '/.aeat-worker-' . bin2hex(random_bytes(8));
        try {
            $data = json_encode($report, JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $handle = @fopen($tmp, 'x');
            if ($handle === false) return false;
            try {
                if (!@chmod($tmp, 0600)) return false;
                $written = 0;
                while ($written < strlen($data)) {
                    $bytes = @fwrite($handle, substr($data, $written));
                    if ($bytes === false || $bytes === 0) return false;
                    $written += $bytes;
                }
                if (!@fflush($handle)) return false;
            } finally {
                fclose($handle);
            }
            return @rename($tmp, $target);
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }
}
