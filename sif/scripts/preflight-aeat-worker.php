<?php

use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner};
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
    echo json_encode([
        'ok' => false,
        'ready_to_send' => false,
        'checks' => ['config_ready' => false, 'schema_ready' => false],
        'queue' => null,
        'invoice_type_scope' => null,
        'alerts' => ['CONFIGURATION_INVALID'],
        'configuration_error' => 'AEAT_CONFIGURATION_CHECK_FAILED',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
} finally {
    restore_error_handler();
}
$result = [
    'ok' => false,
    // Remain fail-closed until all database, fiscal-scope and queue checks complete.
    'ready_to_send' => false,
    // Database structure is unknown until the read-only migration audit succeeds.
    'checks' => array_merge($preflight['checks'], ['schema_ready' => false]),
    // Report failed REQUIRED AEAT configuration checks by stable key only.
    // Diagnostic-only keys (e.g. the unused production endpoint in TEST)
    // are deliberately excluded. No configured values ever leave the worker.
    'configuration_failed_checks' => array_values(array_slice(array_filter(
        (array) ($preflight['required_checks'] ?? []),
        static fn (mixed $key): bool =>
            is_string($key) && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $key) === 1
            && (($preflight['checks'][$key] ?? false) !== true)
    ), 0, 30)),
    'environment' => $config['env'] ?? 'local',
    'aeat_mode' => $config['aeat']['mode'] ?? 'disabled',
    'production_release_gate_ready' => $preflight['checks']['production_release_gate_ready'] ?? false,
    'queue' => null,
    'invoice_type_scope' => null,
    'schema_audit' => ['failed_check_count' => null, 'failed_check_keys' => []],
    'error_stage' => null,
    'alerts' => [],
];

try {
    $stage = 'SIF_DATABASE';
    $db = ConnectionFactory::make($config);
    $stage = 'SCHEMA_AUDIT';
    $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
    // The AEAT worker checks every deployed migration hash and declared
    // column. Report only bounded, repository-owned CHECK KEYS so an
    // unapplied migration is distinguishable from an AEAT transport failure.
    // Never include SQL, DB values, credentials, raw errors or private paths.
    $failedKeys = [];
    foreach ($schemaChecks as $key => $valid) {
        if ($valid === true) continue;
        if (is_string($key) && preg_match('/^[a-zA-Z0-9_.:\\-]{1,200}$/D', $key) === 1) {
            $failedKeys[] = $key;
        }
    }
    $result['schema_audit'] = [
        'failed_check_count' => count(array_filter(
            $schemaChecks, static fn (mixed $valid): bool => $valid !== true
        )),
        'failed_check_keys' => array_slice($failedKeys, 0, 30),
        'truncated' => count($failedKeys) > 30,
    ];
    $result['checks']['schema_ready'] = $result['schema_audit']['failed_check_count'] === 0;
    if (!$result['checks']['schema_ready']) {
        $result['alerts'][] = 'SCHEMA_NOT_READY';
        throw new \RuntimeException('SIF schema is not ready for AEAT preflight.');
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
    $result['database_error'] = 'DATABASE_OR_SCHEMA_CHECK_FAILED';
    $result['error_stage'] = $stage ?? 'UNKNOWN';
    $result['ready_to_send'] = false;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($result['ok'] ? 0 : 1);
