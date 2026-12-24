<?php

use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner, AeatOperationalReadinessInspector};
use Prisma\Sif\Repository\FiscalQueueMetricsRepository;
use Prisma\Sif\Service\{AeatPreflight, AeatQueueOperationalAlerts, FiscalRuntimeFlags};
use Prisma\Sif\Service\InvoiceTypeCoverageAuditService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

// Configuration is checked before any database connection. Malformed local
// secrets/AEAT retry limits must produce a redacted machine-readable NO-GO,
// not an uncaught PHP stack trace that may expose private runtime paths.
// Convert PHP warnings from malformed runtime INI or required files into
// redacted bootstrap errors; PHP's default warning handler may reveal paths.
// Keep the handler scoped to the bootstrap, never the subsequent DB checks.
// Comvive does not expose stdout reliably. Persist a private, redacted DEV
// snapshot for FTP retrieval; never touch the fiscal queue or send to AEAT.
// Only known booleans, counters, statuses and check names leave this process.
$saveDevReport = static function (array $result): bool {
    if (getenv('SIF_ENV') !== 'development') {
        return true; // Existing TEST/PRE/PROD CLI behavior is unchanged.
    }
    $root = dirname(__DIR__);
    $private = $root . '/private';
    $directory = $private . '/logs';
    $target = $directory . '/aeat-preflight-last.json';

    $checks = [];
    foreach (($result['checks'] ?? []) as $name => $passed) {
        if (is_string($name) && preg_match('/^[a-z0-9_]{1,90}$/D', $name)
            && is_bool($passed)) {
            $checks[$name] = $passed;
        }
    }
    $failedSchemaChecks = [];
    foreach (($result['schema_failed_checks'] ?? []) as $name) {
        if (is_string($name) && preg_match('/^[A-Za-z0-9_.:-]{1,180}$/D', $name)) {
            $failedSchemaChecks[] = $name;
        }
    }
    $alerts = [];
    foreach (($result['alerts'] ?? []) as $code) {
        if (is_string($code) && preg_match('/^[A-Z0-9_]{1,90}$/D', $code)) {
            $alerts[] = $code;
        }
    }
    $report = [
        'diagnostic_version' => 'AEAT_TEST_PREFLIGHT_PRIVATE_V1',
        'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'mode' => 'READ_ONLY',
        'environment' => 'development',
        'aeat_mode' => ($result['aeat_mode'] ?? null) === 'test' ? 'test' : 'NOT_TEST_OR_UNAVAILABLE',
        'ok' => ($result['ok'] ?? false) === true,
        'technical_ready' => ($result['technical_ready'] ?? false) === true,
        'aeat_send_enabled' => $result['aeat_send_enabled'] ?? null,
        'ready_to_send' => ($result['ready_to_send'] ?? false) === true,
        'status' => $result['status'],
        'migration_audit_checked' => ($result['migration_audit_checked'] ?? false) === true,
        'aeat_operational_ready' => ($result['checks']['aeat_operational_ready'] ?? false) === true,
        'checks' => $checks,
        'schema_failed_total' => is_int($result['schema_failed_total'] ?? null)
            ? $result['schema_failed_total'] : null,
        'schema_failed_checks' => $failedSchemaChecks,
        'queue' => null,
        'invoice_type_scope' => null,
        'alerts' => $alerts,
    ];
    foreach (['configuration_error', 'database_error'] as $key) {
        $value = $result[$key] ?? null;
        if (is_string($value) && preg_match('/^[A-Z0-9_]{1,90}$/D', $value)) {
            $report[$key] = $value;
        }
    }
    if (is_array($result['queue'] ?? null)) {
        $queue = $result['queue'];
        $safe = ['counts' => [], 'head' => null];
        foreach (['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'SENT', 'DEAD_LETTER'] as $state) {
            $count = $queue['counts'][$state] ?? null;
            if (is_int($count) && $count >= 0) {
                $safe['counts'][$state] = $count;
            }
        }
        foreach (['due', 'stale_locks', 'unresolved_dead_letter', 'resolved_terminal',
            'continued_terminal', 'blocked_terminal', 'previously_attempted_pending', 'unreconciled_attempts'] as $key) {
            $count = $queue[$key] ?? null;
            if (is_int($count) && $count >= 0) {
                $safe[$key] = $count;
            }
        }
        if (is_bool($queue['flow_control_hold'] ?? null)) {
            $safe['flow_control_hold'] = $queue['flow_control_hold'];
        }
        if (is_array($queue['head'] ?? null)) {
            $head = $queue['head'];
            $safe['head'] = [
                'queue_id' => is_int($head['queue_id'] ?? null) ? $head['queue_id'] : null,
                'status' => in_array($head['status'] ?? null,
                    ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'DEAD_LETTER'], true)
                    ? $head['status'] : 'UNKNOWN',
                'attempts' => is_int($head['attempts'] ?? null) ? $head['attempts'] : null,
            ];
        }
        $report['queue'] = $safe;
    }
    if (is_array($result['invoice_type_scope'] ?? null)) {
        $scope = $result['invoice_type_scope'];
        $counts = [];
        foreach (($scope['counts_by_type'] ?? []) as $type => $count) {
            if (is_string($type) && preg_match('/^[A-Z0-9_()]{1,30}$/D', $type)
                && is_int($count) && $count >= 0) {
                $counts[$type] = $count;
            }
        }
        $report['invoice_type_scope'] = [
            'total_invoices' => is_int($scope['total_invoices'] ?? null)
                ? $scope['total_invoices'] : null,
            'counts_by_type' => $counts,
            'f3_count' => is_int($scope['f3_count'] ?? null) ? $scope['f3_count'] : null,
            'f3_absent' => ($scope['f3_absent'] ?? null) === true,
        ];
    }

    try {
        if (!is_dir($private) || is_link($private) || realpath($private) !== $private) {
            return false;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
            return false;
        }
        if (is_link($directory) || realpath($directory) !== $directory || is_link($target)) {
            return false;
        }
        $bytes = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $tmp = $directory . '/.aeat-preflight-' . bin2hex(random_bytes(8));
        try {
            $file = @fopen($tmp, 'x');
            if ($file === false) return false;
            try {
                if (!@chmod($tmp, 0600)) return false;
                $written = 0;
                while ($written < strlen($bytes)) {
                    $n = @fwrite($file, substr($bytes, $written));
                    if (!is_int($n) || $n < 1) return false;
                    $written += $n;
                }
                if (!@fflush($file)) return false;
            } finally {
                fclose($file);
            }
            return @rename($tmp, $target);
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    } catch (\Throwable) {
        return false;
    }
};

$finishPreflight = static function (array $result) use ($saveDevReport): never {
    $result['status'] = ($result['technical_ready'] ?? false) !== true
        ? 'REVIEW_REQUIRED'
        : (($result['aeat_send_enabled'] ?? null) === false
            ? 'AEAT_SEND_DISABLED'
            : (($result['ready_to_send'] ?? false) === true
                ? (($result['migration_audit_checked'] ?? false) === true
                    ? 'READY_NO_SEND' : 'AEAT_OPERATIONAL_READY_NO_SEND')
                : 'REVIEW_REQUIRED'));
    $saved = $saveDevReport($result);
    if (!$saved) {
        fwrite(STDERR, "AEAT_PREFLIGHT_PRIVATE_REPORT_UNAVAILABLE\n");
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES), PHP_EOL;
    // Preserve the conservative exit-code contract for existing send gates.
    exit(($result['ready_to_send'] ?? false) === true && $saved ? 0 : 1);
};

set_error_handler(static function (int $severity): never {
    throw new \ErrorException('AEAT preflight bootstrap failed.', 0, $severity);
});

try {
    require dirname(__DIR__) . '/src/autoload.php';
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
    $config['aeat']['evidence_directory'] = getenv('SIF_AEAT_EVIDENCE_DIR') ?: '';
    $aeatEnabled = FiscalRuntimeFlags::aeatEnabled();
    $preflight = (new AeatPreflight())->check($config['aeat'] ?? []);
    $staleLockSeconds = AeatQueueOperationalAlerts::staleLockSeconds(getenv('SIF_AEAT_STALE_LOCK_SECONDS'));
} catch (\Throwable $exception) {
    $finishPreflight([
        'ok' => false,
        'technical_ready' => false,
        'aeat_send_enabled' => null,
        'ready_to_send' => false,
        'checks' => ['config_ready' => false, 'schema_ready' => false],
        'queue' => null,
        'invoice_type_scope' => null,
        'alerts' => ['CONFIGURATION_INVALID'],
        'configuration_error' => 'AEAT_CONFIGURATION_CHECK_FAILED',
    ]);
} finally {
    restore_error_handler();
}
$result = [
    'ok' => false,
    'technical_ready' => false,
    'aeat_send_enabled' => $preflight['aeat_send_enabled'],
    // Remain fail-closed until all database, fiscal-scope and queue checks complete.
    'ready_to_send' => false,
    // Database structure is unknown until the read-only migration audit succeeds.
    'checks' => array_merge($preflight['checks'], ['schema_ready' => false]),
    'configuration_failed_checks' => array_values(array_slice(array_filter(
        (array) ($preflight['required_checks'] ?? []),
        static fn (mixed $key): bool => is_string($key)
            && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $key) === 1
            && (($preflight['checks'][$key] ?? false) !== true)
    ), 0, 30)),
    'schema_audit' => ['status' => 'NOT_RUN', 'failed_check_count' => null, 'failed_check_keys' => []],
    // Historical migration audit is a separate deployment concern. It remains
    // required for PRE/PROD; DEV AEAT TEST uses only the operational contract.
    'migration_audit_checked' => false,
    'error_stage' => null,
    'environment' => $config['env'] ?? 'local',
    'aeat_mode' => $config['aeat']['mode'] ?? 'disabled',
    'production_release_gate_ready' => $preflight['checks']['production_release_gate_ready'] ?? false,
    'queue' => null,
    'invoice_type_scope' => null,
    'alerts' => [],
];

try {
    $stage = 'SIF_DATABASE';
    $db = ConnectionFactory::make($config);
    // Dedicated AEAT runtime readiness, independent of the global history
    // ledger: critical schema shape, FKs, unique keys and full fiscal chain.
    $stage = 'AEAT_OPERATIONAL_AUDIT';
    $operational = (new AeatOperationalReadinessInspector())
        ->inspect($db, (string) ($config['env'] ?? ''));
    $result['checks']['aeat_operational_ready'] = ($operational['ready'] ?? false) === true;
    $result['full_global_chain_prechecked'] =
        ($operational['full_chain_verified'] ?? false) === true;
    if (!$result['checks']['aeat_operational_ready']) {
        throw new \RuntimeException('AEAT operational readiness is not verified.');
    }

    // Retain the historical migration audit for PRE and PROD. DEV's AEAT TEST
    // path does not need the unrelated 85 migration-ledger registrations.
    if (in_array(($config['env'] ?? null), ['preproduction', 'production'], true)) {
        $stage = 'SCHEMA_AUDIT';
        $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
        $failedSchemaChecks = array_keys(array_filter($schemaChecks,
            static fn ($passed): bool => $passed !== true));
        $result['migration_audit_checked'] = true;
        $result['schema_failed_total'] = count($failedSchemaChecks);
        $result['schema_failed_checks'] = array_slice($failedSchemaChecks, 0, 40);
        $result['schema_audit'] = [
            'status' => $failedSchemaChecks === [] ? 'PASS' : 'FAILED',
            'failed_check_count' => count($failedSchemaChecks),
            'failed_check_keys' => array_slice($failedSchemaChecks, 0, 30),
            'truncated' => count($failedSchemaChecks) > 30,
        ];
        $result['checks']['schema_ready'] = $failedSchemaChecks === [];
        if (!$result['checks']['schema_ready']) {
            $result['alerts'][] = 'SCHEMA_NOT_READY';
            throw new \RuntimeException('SIF deployment audit is not ready.');
        }
    } else {
        $result['schema_audit']['status'] = 'NOT_EVALUATED_FOR_AEAT_TEST';
        // Historical schema_ready remains FALSE because it was NOT audited.
        // This is distinct from aeat_operational_ready (verified above).
    }

    $stage = 'QUEUE_READ';
    $metrics = (new FiscalQueueMetricsRepository())->snapshot(
        $db,
        $staleLockSeconds,
        $aeatEnabled
    );
    $result['queue'] = $metrics;

    // DEC-AEAT-F3-2026-10-04: F3 is outside the declared SIF PrisMa 1.0.0 scope.
    // Keep the AEAT worker fail-closed if the authoritative SIF DB contradicts that decision.
    $stage = 'INVOICE_TYPE_SCOPE';
    $invoiceTypeScope = (new InvoiceTypeCoverageAuditService())->audit($db);
    $result['invoice_type_scope'] = [
        'decision' => 'DEC-AEAT-F3-2026-10-04',
        'total_invoices' => $invoiceTypeScope['total_invoices'],
        'counts_by_type' => $invoiceTypeScope['counts_by_type'],
        'f3_count' => $invoiceTypeScope['f3_count'],
        'f3_absent' => $invoiceTypeScope['f3_absent'],
    ];
    if (!$invoiceTypeScope['f3_absent']) {
        $result['alerts'][] = 'F3_OUT_OF_DECLARED_SCOPE';
    }

    $stage = 'QUEUE_ALERTS';
    $deadLetterThreshold = AeatQueueOperationalAlerts::positiveThreshold(getenv('SIF_AEAT_DEAD_LETTER_ALERT'), 1);
    $dueThreshold = AeatQueueOperationalAlerts::positiveThreshold(getenv('SIF_AEAT_DUE_ALERT'), 100);
    $maxAttempts = $config['aeat']['max_attempts'] ?? 3;

    $result['alerts'] = array_merge(
        $result['alerts'],
        (new AeatQueueOperationalAlerts())->evaluate($metrics, $deadLetterThreshold, $dueThreshold, $maxAttempts, $aeatEnabled)
    );

    $result['technical_ready'] = $preflight['technical_ready']
        && ($result['checks']['aeat_operational_ready'] ?? false) === true
        && $result['alerts'] === [];
    $result['ready_to_send'] = $result['technical_ready']
        && $result['aeat_send_enabled'] === true;
    $result['ok'] = $result['ready_to_send'];
} catch (\Throwable $exception) {
    // Never return DB/schema/credential details in an exportable diagnostic.
    if (($stage ?? '') === 'AEAT_OPERATIONAL_AUDIT') {
        $result['alerts'][] = 'AEAT_OPERATIONAL_AUDIT_FAILED';
    }
    $result['database_error'] = 'DATABASE_OR_SCHEMA_CHECK_FAILED';
    $result['error_stage'] = $stage ?? 'UNKNOWN';
    $result['ready_to_send'] = false;
}

$finishPreflight($result);
