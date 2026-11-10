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
    // The environment/mode must not claim to be verified before config loads.
    'environment' => 'UNVERIFIED',
    'mode' => 'UNVERIFIED',
    'diagnostic_version' => 'UC058_RECOVERY_STARTUP_V2',
    'ok' => false,
    'read_only' => true,
    'results' => [],
];

$stage = 'CONFIG_LOAD';
try {
    $config = require $root . '/config/sif.php';
    $stage = 'ENVIRONMENT_GUARD';
    $isDevelopment = ($config['env'] ?? null) === 'development'
        && getenv('SIF_ENV') === 'development';
    $report['configuration'] = [
        'sif_environment_development' => $isDevelopment,
        'runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    ];
    if (!$isDevelopment) {
        $report['error_code'] = 'RECOVERY_DEV_ENV_NOT_CONFIRMED';
        throw new \RuntimeException('RECOVERY_DEV_ONLY');
    }
    $report['environment'] = 'development';

    $stage = 'MODE_GUARD';
    $report['configuration']['mode_explicit'] =
        getenv('SIF_UC058_COURSE_RECOVERY_DEV_MODE') !== false;
    $mode = strtoupper(trim((string)
        (getenv('SIF_UC058_COURSE_RECOVERY_DEV_MODE') ?: 'INSPECT')));
    if (!in_array($mode, ['INSPECT', 'APPLY'], true)) {
        $report['error_code'] = 'RECOVERY_INVALID_MODE';
        throw new \RuntimeException('RECOVERY_INVALID_MODE');
    }
    $report['mode'] = $mode;
    $report['read_only'] = $mode === 'INSPECT';
    if ($mode === 'APPLY'
        && getenv('SIF_UC058_COURSE_RECOVERY_DEV_ENABLED') !== '1') {
        $report['error_code'] = 'RECOVERY_WRITE_DISABLED';
        throw new \RuntimeException('RECOVERY_WRITE_DISABLED');
    }

    $stage = 'ORDER_LIST_GUARD';
    $raw = (string) (getenv('SIF_UC058_COURSE_RECOVERY_DEV_ORDERS') ?: '');
    $report['configuration']['orders_configured'] = trim($raw) !== '';
    if (trim($raw) === '') {
        $report['error_code'] = 'RECOVERY_ORDERS_NOT_CONFIGURED';
        throw new \RuntimeException('RECOVERY_ORDERS_NOT_CONFIGURED');
    }
    $orders = array_map('trim', explode(',', $raw));
    if (count($orders) > 5
        || count($orders) !== count(array_unique($orders))) {
        $report['error_code'] = 'RECOVERY_ORDER_LIST_INVALID';
        throw new \RuntimeException('RECOVERY_ORDER_LIST_INVALID');
    }
    foreach ($orders as $order) {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            $report['error_code'] = 'RECOVERY_ORDER_LIST_INVALID';
            throw new \RuntimeException('RECOVERY_ORDER_LIST_INVALID');
        }
    }
    $report['order_count'] = count($orders);

    $stage = 'INITIAL_REPORT_WRITE';
    if (!$save($report + ['status' => 'STARTED'])) {
        $report['error_code'] = 'RECOVERY_PRIVATE_LOG_UNAVAILABLE';
        throw new \RuntimeException('RECOVERY_PRIVATE_LOG_UNAVAILABLE');
    }
    $stage = 'SOURCE_PARITY';
    // For this particular incident, proving which PHP source is physically
    // deployed is essential: GitHub/main and the FTP server are independent.
    // Compare Git blob hashes, without publishing code, paths or secrets.
    // A stale producer can still throw the original historic error. Refuse
    // APPLY (and report BLOCKED in INSPECT) until these bytes are aligned.
    $requiredSources = [
        'course_notification_producer' => [
            'src/Service/CoursePaymentNotificationService.php',
            '26bb4a22aa71419d45af49f20f21aef15c0c606e',
        ],
        'billing_email_resolver' => [
            'src/Service/CoursePaymentBillingRecipient.php',
            'b3e8e0a0e03dc1f1c3c29f17f54a1820f836263d',
        ],
        'course_notification_sender' => [
            'scripts/process-course-notification-outbox.php',
            '642a274fb40c3960f210a66836caae62197dcf10',
        ],
        'postcommit_recovery_service' => [
            'src/Service/CoursePaymentPostcommitNoticeRecovery.php',
            'bbadba77c9c6def6f653ef7766216dfcfc058d9a',
        ],
    ];
    $report['source_parity'] = [];
    $allSourcesMatch = true;
    foreach ($requiredSources as $label => [$sourcePath, $expectedSha]) {
        $file = $root . '/' . $sourcePath;
        $real = realpath($file);
        $bytes = false;
        if (is_string($real)
            && str_starts_with(str_replace('\\', '/', $real),
                rtrim(str_replace('\\', '/', $root), '/') . '/')
            && is_file($real) && !is_link($file) && is_readable($real)
            && ($size = @filesize($real)) !== false
            && $size <= 1048576) {
            $bytes = @file_get_contents($real);
        }
        $match = is_string($bytes)
            && hash_equals(
                $expectedSha,
                sha1('blob ' . strlen($bytes) . "\0" . $bytes)
            );
        $report['source_parity'][$label] = $match ? 'MATCH' : 'MISMATCH_OR_MISSING';
        if (!$match) {
            $allSourcesMatch = false;
        }
    }
    if (!$allSourcesMatch) {
        $report['error_code'] = 'RECOVERY_DEPLOYMENT_VERSION_MISMATCH';
        throw new \RuntimeException('Recovery source deployment is not aligned');
    }

    $stage = 'AUTOLOAD';
    require $root . '/src/autoload.php';

    $stage = 'SIF_DATABASE_CONNECT';
    $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $stage = 'WEB_DATABASE_CONNECT';
    $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    $stage = 'RECOVERY_SERVICE_SETUP';
    $service = new \Prisma\Sif\Service\CoursePaymentPostcommitNoticeRecovery();
    $stage = 'ORDER_INSPECTION';
    $allOk = true;
    foreach ($orders as $order) {
        try {
            $result = $service->run($sif, $web, $order, $mode === 'APPLY');
            $report['results'][] = $result;
            if (!in_array($result['status'] ?? null,
                ['READY_TO_ENQUEUE', 'ENQUEUED'], true)) {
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
    $stage = 'FINISHED';
} catch (\Throwable) {
    // Never copy raw exceptions, SQL, secrets or absolute paths into the FTP
    // report. Stage names and codes are fixed literals owned by this script.
    $report['error_code'] ??= match ($stage) {
        'CONFIG_LOAD' => 'RECOVERY_CONFIG_LOAD_FAILED',
        'ENVIRONMENT_GUARD' => 'RECOVERY_DEV_ENV_NOT_CONFIRMED',
        'MODE_GUARD' => 'RECOVERY_INVALID_MODE',
        'ORDER_LIST_GUARD' => 'RECOVERY_ORDER_LIST_INVALID',
        'INITIAL_REPORT_WRITE' => 'RECOVERY_PRIVATE_LOG_UNAVAILABLE',
        'SOURCE_PARITY' => 'RECOVERY_DEPLOYMENT_VERSION_MISMATCH',
        'AUTOLOAD' => 'RECOVERY_AUTOLOAD_FAILED',
        'SIF_DATABASE_CONNECT' => 'RECOVERY_SIF_DB_UNAVAILABLE',
        'WEB_DATABASE_CONNECT' => 'RECOVERY_WEB_DB_UNAVAILABLE',
        'RECOVERY_SERVICE_SETUP' => 'RECOVERY_SERVICE_UNAVAILABLE',
        default => 'RECOVERY_STARTUP_FAILED',
    };
    $report['status'] = 'BLOCKED';
}
$report['startup_stage'] = $stage;
$report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');

if (!$save($report)) {
    fwrite(STDERR, "RECOVERY_PRIVATE_LOG_UNAVAILABLE\n");
    exit(1);
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit(($report['ok'] ?? false) ? 0 : 1);
