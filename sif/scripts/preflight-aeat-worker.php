<?php

use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner, AeatDevTestKnownDriftGate};
use Prisma\Sif\Repository\FiscalQueueMetricsRepository;
use Prisma\Sif\Service\{AeatPreflight, AeatQueueOperationalAlerts};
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
        'ready_to_send' => ($result['ready_to_send'] ?? false) === true,
        'status' => ($result['ready_to_send'] ?? false) === true && ($result['ok'] ?? false) === true
            ? ((($result['dev_test_known_drift_gate'] ?? false) === true)
                ? 'LIMITED_DEV_TEST_READY_NO_SEND' : 'READY_NO_SEND')
            : 'REVIEW_REQUIRED',
        'dev_test_known_drift_gate' => ($result['dev_test_known_drift_gate'] ?? false) === true,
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
        foreach (['due', 'stale_locks', 'unresolved_dead_letter', 'resolved_terminal'] as $key) {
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
    $saved = $saveDevReport($result);
    if (!$saved) {
        fwrite(STDERR, "AEAT_PREFLIGHT_PRIVATE_REPORT_UNAVAILABLE\n");
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(($result['ok'] ?? false) === true && $saved ? 0 : 1);
};

set_error_handler(static function (int $severity): never {
    throw new \ErrorException('AEAT preflight bootstrap failed.', 0, $severity);
});

try {
    require dirname(__DIR__) . '/src/autoload.php';
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    $config = require dirname(__DIR__) . '/config/sif.php';
    $config['aeat']['evidence_directory'] = getenv('SIF_AEAT_EVIDENCE_DIR') ?: '';
    $preflight = (new AeatPreflight())->check($config['aeat'] ?? []);
    $staleLockSeconds = AeatQueueOperationalAlerts::staleLockSeconds(getenv('SIF_AEAT_STALE_LOCK_SECONDS'));
} catch (\Throwable $exception) {
    $finishPreflight([
        'ok' => false,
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
    'schema_audit' => ['failed_check_count' => null, 'failed_check_keys' => []],
    // Keep the original schema_ready=false whenever the full ledger audit
    // fails. A DEV TEST exception must never be reported as full SIF readiness.
    'dev_test_known_drift_gate' => false,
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
    $stage = 'SCHEMA_AUDIT';
    $migrationRunner = new MigrationRunner(dirname(__DIR__) . '/database');
    $schemaChecks = $migrationRunner->inspect($db);
    // Expose only public schema-check identifiers, never SQL or credentials.
    $failedSchemaChecks = array_keys(array_filter($schemaChecks,
        static fn ($passed): bool => $passed !== true));
    $result['schema_failed_total'] = count($failedSchemaChecks);
    $result['schema_failed_checks'] = array_slice($failedSchemaChecks, 0, 40);
    $result['schema_audit'] = [
        'failed_check_count' => count($failedSchemaChecks),
        'failed_check_keys' => array_slice($failedSchemaChecks, 0, 30),
        'truncated' => count($failedSchemaChecks) > 30,
    ];
    $result['checks']['schema_ready'] = $failedSchemaChecks === [];
    if (!$result['checks']['schema_ready']) {
        if (AeatDevTestKnownDriftGate::enabled($config)) {
            $stage = 'DEV_TEST_KNOWN_DRIFT_GATE';
            // Distinct from schema_ready: this only allows bounded test-mode
            // readiness after a full global fiscal chain verification.
            $bridge = (new AeatDevTestKnownDriftGate())
                ->assertReady($db, $migrationRunner, $schemaChecks);
            $result['dev_test_known_drift_gate'] = true;
            $result['checks']['aeat_dev_test_operational_ready'] =
                ($bridge['full_chain_verified'] ?? false) === true;
        } else {
            $result['alerts'][] = 'SCHEMA_NOT_READY';
            throw new \RuntimeException('SIF schema is not ready for AEAT preflight.');
        }
    }

    $stage = 'QUEUE_READ';
    $metrics = (new FiscalQueueMetricsRepository())->snapshot(
        $db,
        $staleLockSeconds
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
        (new AeatQueueOperationalAlerts())->evaluate($metrics, $deadLetterThreshold, $dueThreshold, $maxAttempts)
    );

    $result['ok'] = $preflight['ready'] && $result['alerts'] === [];
    $result['ready_to_send'] = $result['ok'];
} catch (\Throwable $exception) {
    // Never return DB/schema/credential details in an exportable diagnostic.
    if (($stage ?? '') === 'DEV_TEST_KNOWN_DRIFT_GATE') {
        $result['alerts'][] = 'DEV_TEST_KNOWN_DRIFT_GATE_REJECTED';
    }
    $result['database_error'] = 'DATABASE_OR_SCHEMA_CHECK_FAILED';
    $result['error_stage'] = $stage ?? 'UNKNOWN';
    $result['ready_to_send'] = false;
}

$finishPreflight($result);
