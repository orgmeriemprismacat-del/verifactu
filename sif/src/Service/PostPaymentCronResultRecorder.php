<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private Comvive worker-result journal; whitelist only non-sensitive fields.
 * Recording is required before invoking a transport or document writer.
 */
final class PostPaymentCronResultRecorder
{
    private const ROLES = [
        'AEAT_TEST' => 'postpayment-aeat-test-last.json',
        'PDF' => 'postpayment-pdf-last.json',
        'COURSE_SMTP_QA' => 'postpayment-course-mail-last.json',
        'COURSE_LEGACY_PLAN' => 'course-legacy-notice-plan-last.json',
        'COURSE_LEGACY_SMTP_QA' => 'course-legacy-notice-mail-last.json',
    ];

    public static function blocked(string $root, string $role, string $code): void
    {
        if (!isset(self::ROLES[$role])) return;
        self::store($root, $role, [
            'started_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'environment' => 'development',
            'status' => 'BLOCKED',
            'error_code' => $code,
            'worker_result' => null,
        ]);
    }

    public static function arm(string $root, string $role): bool
    {
        if (!isset(self::ROLES[$role])) {
            return false;
        }
        $started = gmdate('Y-m-d\TH:i:s\Z');
        if (!self::store($root, $role, [
            'started_at_utc' => $started,
            'environment' => 'development',
            'status' => 'STARTED',
        ])) {
            return false;
        }

        // Capture canonical CLI output even when its script terminates using
        // exit(). Never copy raw JSON, SMTP content or AEAT response to file.
        ob_start();
        register_shutdown_function(static function () use ($root, $role, $started): void {
            $raw = ob_get_contents();
            if (ob_get_level() > 0) ob_end_clean();
            $data = is_string($raw) && strlen($raw) < 65536
                ? json_decode($raw, true) : null;
            $payload = is_array($data) ? $data : [];
            $success = ($payload['ok'] ?? null) === true;
            $state = $payload['status'] ?? null;
            $summary = [
                'started_at_utc' => $started,
                'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
                'environment' => 'development',
                'status' => $success ? 'SUCCEEDED' : 'BLOCKED_OR_FAILED',
                'worker_result' => [
                    'ok' => $success,
                    'status' => is_string($state) && preg_match('/^[A-Z0-9_]{1,45}$/D', $state)
                        ? $state : 'UNKNOWN',
                ],
            ];
            // Retain only aggregate integers, not invoices, addresses or
            // provider/AEAT payload details.
            foreach (['selected', 'processed', 'failed', 'not_sent', 'attempts',
                'scanned_confirmed', 'scanned_denied', 'eligible_messages',
                'enqueued', 'reused', 'review'] as $key) {
                if (isset($payload[$key]) && is_int($payload[$key])
                    && $payload[$key] >= 0) {
                    $summary['worker_result'][$key] = $payload[$key];
                }
            }
            if (!self::store($root, $role, $summary)) {
                fwrite(STDERR, "POSTPAYMENT_WORKER_REPORT_WRITE_FAILED\n");
            }
            echo json_encode(['status' => $summary['status'], 'role' => $role],
                JSON_UNESCAPED_SLASHES), PHP_EOL;
        });
        return true;
    }

    private static function store(string $root, string $role, array $report): bool
    {
        $private = $root . '/private';
        $directory = $private . '/logs';
        $target = $directory . '/' . self::ROLES[$role];
        if (!is_dir($private) || is_link($private)
            || realpath($private) !== $private) {
            return false;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700)
            && !is_dir($directory)) return false;
        if (is_link($directory) || realpath($directory) !== $directory
            || is_link($target)) return false;
        $tmp = $directory . '/.postpayment-run-' . bin2hex(random_bytes(8));
        try {
            $bytes = json_encode($report, JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $handle = @fopen($tmp, 'x');
            if ($handle === false) return false;
            try {
                if (!@chmod($tmp, 0600)) return false;
                $written = 0;
                while ($written < strlen($bytes)) {
                    $n = @fwrite($handle, substr($bytes, $written));
                    if ($n === false || $n === 0) return false;
                    $written += $n;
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
