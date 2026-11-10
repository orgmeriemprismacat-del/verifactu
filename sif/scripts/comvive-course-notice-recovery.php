<?php

declare(strict_types=1);

/**
 * Comvive's "Execute PHP file" needs a no-argument CLI adapter.
 * INSPECT is read-only and the default. APPLY only enqueues notification
 * outbox rows (never payment/factura, SMTP, queue or incident updates).
 *
 * Private runtime-secrets.ini:
 * SIF_UC058_COURSE_RECOVERY_DEV_ORDERS="375760856418,622133539556"
 * SIF_UC058_COURSE_RECOVERY_DEV_MODE="INSPECT"
 * SIF_UC058_COURSE_RECOVERY_DEV_ENABLED="0"
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
$reportPath = $root . '/private/logs/course-notice-recovery-last.json';

/** @param array<string, mixed> $report */
$save = static function (array $report) use ($root, $reportPath): bool {
    $private = $root . '/private';
    if (!is_dir($private) || is_link($private)
        || realpath($private) !== $private) {
        return false;
    }
    $dir = $private . '/logs';
    if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
        return false;
    }
    if (is_link($dir) || realpath($dir) !== $dir || is_link($reportPath)) {
        return false;
    }

    $temp = $dir . '/.course-notice-recovery-' . bin2hex(random_bytes(8)) . '.tmp';
    try {
        $json = json_encode($report,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $handle = @fopen($temp, 'x');
        if ($handle === false) {
            return false;
        }
        try {
            if (!@chmod($temp, 0600)) {
                return false;
            }
            $offset = 0;
            while ($offset < strlen($json)) {
                $bytes = @fwrite($handle, substr($json, $offset));
                if ($bytes === false || $bytes === 0) {
                    return false;
                }
                $offset += $bytes;
            }
            if (!@fflush($handle)) {
                return false;
            }
        } finally {
            fclose($handle);
        }
        return @rename($temp, $reportPath);
    } finally {
        if (is_file($temp)) {
            @unlink($temp);
        }
    }
};

$report = [
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'environment' => 'development',
    'mode' => 'INSPECT',
    'ok' => false,
    'read_only' => true,
    'results' => [],
];

try {
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('RECOVERY_DEV_ONLY');
    }

    $mode = strtoupper(trim((string)
        (getenv('SIF_UC058_COURSE_RECOVERY_DEV_MODE') ?: 'INSPECT')));
    if (!in_array($mode, ['INSPECT', 'APPLY'], true)) {
        throw new \RuntimeException('RECOVERY_INVALID_MODE');
    }
    $report['mode'] = $mode;
    $report['read_only'] = $mode === 'INSPECT';
    if ($mode === 'APPLY'
        && getenv('SIF_UC058_COURSE_RECOVERY_DEV_ENABLED') !== '1') {
        throw new \RuntimeException('RECOVERY_WRITE_DISABLED');
    }

    $raw = (string) (getenv('SIF_UC058_COURSE_RECOVERY_DEV_ORDERS') ?: '');
    $orders = array_map('trim', explode(',', $raw));
    if ($raw === '' || count($orders) > 5
        || count($orders) !== count(array_unique($orders))) {
        throw new \RuntimeException('RECOVERY_ORDER_LIST_INVALID');
    }
    foreach ($orders as $order) {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw new \RuntimeException('RECOVERY_ORDER_LIST_INVALID');
        }
    }

    if (!$save($report + ['status' => 'STARTED'])) {
        throw new \RuntimeException('RECOVERY_PRIVATE_LOG_UNAVAILABLE');
    }
    require $root . '/src/autoload.php';

    $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    $service = new \Prisma\Sif\Service\CoursePaymentPostcommitNoticeRecovery();
    $allOk = true;
    foreach ($orders as $order) {
        try {
            $result = $service->run($sif, $web, $order, $mode === 'APPLY');
            $report['results'][] = $result;
            if (!in_array($result['status'] ?? null,
                ['READY_TO_ENQUEUE', 'ENQUEUED', 'EXISTING_NOTICE_REQUIRES_REVIEW'], true)) {
                $allOk = false;
            }
        } catch (\Throwable) {
            // Never leak a database, bank, message, private path or exception.
            $report['results'][] = [
                'ds_order' => $order, 'status' => 'BLOCKED',
                'stage' => $service->stage(),
                'error_code' => 'RECOVERY_PROOF_FAILED',
            ];
            $allOk = false;
        }
    }
    $report['ok'] = $allOk;
    $report['status'] = $allOk ? 'COMPLETE' : 'REVIEW_REQUIRED';
} catch (\Throwable) {
    $report['error_code'] = 'RECOVERY_STARTUP_FAILED';
    $report['status'] = 'BLOCKED';
}
$report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');

if (!$save($report)) {
    fwrite(STDERR, "RECOVERY_PRIVATE_LOG_UNAVAILABLE\n");
    exit(1);
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit(($report['ok'] ?? false) ? 0 : 1);
