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
    'environment' => $config['env'] ?? 'local',
    'aeat_mode' => $config['aeat']['mode'] ?? 'disabled',
    'production_release_gate_ready' => $preflight['checks']['production_release_gate_ready'] ?? false,
    'queue' => null,
    'invoice_type_scope' => null,
    'alerts' => [],
];

try {
    $db = ConnectionFactory::make($config);
    $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
    $result['checks']['schema_ready'] = !in_array(false, $schemaChecks, true);
    if (!$result['checks']['schema_ready']) {
        $result['alerts'][] = 'SCHEMA_NOT_READY';
        throw new \RuntimeException('SIF schema is not ready for AEAT preflight.');
    }

    $metrics = (new FiscalQueueMetricsRepository())->snapshot(
        $db,
        $staleLockSeconds
    );
    $result['queue'] = $metrics;

    // DEC-AEAT-F3-2026-10-04: F3 is outside the declared SIF PrisMa 1.0.0 scope.
    // Keep the AEAT worker fail-closed if the authoritative SIF DB contradicts that decision.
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
    $result['ready_to_send'] = false;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($result['ok'] ? 0 : 1);
