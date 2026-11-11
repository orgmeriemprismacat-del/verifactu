<?php

declare(strict_types=1);

/**
 * PAY-DEV no-argument Comvive entrypoint for the post-payment pipeline.
 * Read-only MySQL inspections of AEAT, PDF and mail for the same DS_ORDERs.
 * Does NOT claim or run workers, create emails, issue invoices, or call AEAT.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
$logPath = $root . '/private/logs/postpayment-pipeline-last.json';
$save = static function (array $result) use ($root, $logPath): bool {
    $private = $root . '/private';
    if (!is_dir($private) || is_link($private)
        || realpath($private) !== $private) {
        return false;
    }
    $dir = $private . '/logs';
    if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
        return false;
    }
    if (is_link($dir) || realpath($dir) !== $dir || is_link($logPath)) {
        return false;
    }
    $tmp = $dir . '/.postpayment-inspect-' . bin2hex(random_bytes(8));
    try {
        $bytes = json_encode($result, JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $handle = @fopen($tmp, 'x');
        if ($handle === false) {
            return false;
        }
        try {
            if (!@chmod($tmp, 0600)) {
                return false;
            }
            $offset = 0;
            $bytes .= "\n";
            while ($offset < strlen($bytes)) {
                $written = @fwrite($handle, substr($bytes, $offset));
                if (!is_int($written) || $written < 1) {
                    return false;
                }
                $offset += $written;
            }
            if (!@fflush($handle)) {
                return false;
            }
        } finally {
            fclose($handle);
        }
        return @rename($tmp, $logPath);
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
};

$report = [
    'diagnostic_version' => 'POSTPAYMENT_3_PIPELINE_V1',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'mode' => 'READ_ONLY',
    'ok' => false,
    'status' => 'BLOCKED',
    'stage' => 'CONFIG',
];

try {
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('Postpayment inspection is DEV-only');
    }
    $report['stage'] = 'ORDERS';
    // Reuse the already configured list for the previously recovered CURS
    // notices. Not derived from HTTP, request parameters or untrusted JSON.
    $raw = trim((string) getenv('SIF_UC058_COURSE_RECOVERY_DEV_ORDERS'));
    $orders = array_map('trim', explode(',', $raw));
    if ($raw === '' || count($orders) > 5
        || count($orders) !== count(array_unique($orders))) {
        throw new \RuntimeException('No unique bounded DS_ORDER list');
    }
    foreach ($orders as $order) {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw new \RuntimeException('Invalid DS_ORDER');
        }
    }
    $report['stage'] = 'SIF_READ';
    require_once $root . '/src/autoload.php';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $report['inspection'] = (new \Prisma\Sif\Service\PostPaymentPipelineInspector())
        ->inspect($db, $orders, $config);
    $report['ok'] = count(array_filter(
        $report['inspection']['orders'] ?? [],
        static fn (array $x): bool => ($x['status'] ?? '') === 'INSPECTED'
    )) === count($orders);
    $report['status'] = $report['ok'] ? 'INSPECTED' : 'REVIEW_REQUIRED';
    $report['stage'] = 'FINISHED';
} catch (\Throwable) {
    // Never expose connection errors, file paths, certificate paths, emails,
    // JSON snapshots, provider payloads or configuration values.
    $report['error_code'] = 'POSTPAYMENT_' . match ($report['stage']) {
        'CONFIG' => 'CONFIG_UNAVAILABLE',
        'ORDERS' => 'ORDER_LIST_INVALID',
        'SIF_READ' => 'SIF_INSPECT_UNAVAILABLE',
        default => 'INSPECTION_FAILED',
    };
}
$report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');
if (!$save($report)) {
    fwrite(STDERR, "POSTPAYMENT_PRIVATE_REPORT_UNAVAILABLE\n");
    exit(1);
}
echo json_encode([
    'ok' => $report['ok'], 'status' => $report['status'],
    'diagnostic_version' => $report['diagnostic_version'],
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($report['ok'] ? 0 : 1);
