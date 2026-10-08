<?php

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Database\{ConnectionFactory, MigrationRunner};
use Prisma\Sif\Repository\FiscalQueueMetricsRepository;
use Prisma\Sif\Service\AeatPreflight;
use Prisma\Sif\Service\InvoiceTypeCoverageAuditService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$config['aeat']['evidence_directory'] = getenv('SIF_AEAT_EVIDENCE_DIR') ?: '';
$preflight = (new AeatPreflight())->check($config['aeat'] ?? []);
$result = [
    'ok' => false,
    'ready_to_send' => false,
    'checks' => $preflight['checks'],
    'required_checks' => $preflight['required_checks'] ?? [],
    'environment' => $config['env'] ?? 'local',
    'aeat_mode' => $config['aeat']['mode'] ?? 'disabled',
    'production_release_gate_ready' => $preflight['checks']['production_release_gate_ready'] ?? false,
    'schema' => null,
    'queue' => null,
    'invoice_type_scope' => null,
    'alerts' => [],
];

try {
    $db = ConnectionFactory::make($config);

    $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
    $schemaReady = !in_array(false, $schemaChecks, true);
    $result['schema'] = [
        'ready' => $schemaReady,
        'failed_checks' => array_keys(array_filter(
            $schemaChecks,
            static fn (bool $ok): bool => !$ok
        )),
    ];
    $result['checks']['schema_ready'] = $schemaReady;
    $result['required_checks'] = array_values(array_unique(array_merge(
        (array) ($result['required_checks'] ?? []),
        ['schema_ready']
    )));
    if (!$schemaReady) {
        $result['alerts'][] = 'SIF_SCHEMA_NOT_READY';
    }

    $metrics = (new FiscalQueueMetricsRepository())->snapshot(
        $db,
        (int) (getenv('SIF_AEAT_STALE_LOCK_SECONDS') ?: 900)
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
    $result['checks']['declared_invoice_scope_valid'] = $invoiceTypeScope['f3_absent'] === true;
    $result['required_checks'] = array_values(array_unique(array_merge(
        (array) ($result['required_checks'] ?? []),
        ['declared_invoice_scope_valid']
    )));
    if (!$invoiceTypeScope['f3_absent']) {
        $result['alerts'][] = 'F3_OUT_OF_DECLARED_SCOPE';
    }

    $deadLetterThreshold = (int) (getenv('SIF_AEAT_DEAD_LETTER_ALERT') ?: 1);
    $dueThreshold = (int) (getenv('SIF_AEAT_DUE_ALERT') ?: 100);

    if (($metrics['counts']['DEAD_LETTER'] ?? 0) >= $deadLetterThreshold) {
        $result['alerts'][] = 'DEAD_LETTER_THRESHOLD';
    }
    if (($metrics['due'] ?? 0) >= $dueThreshold) {
        $result['alerts'][] = 'DUE_QUEUE_THRESHOLD';
    }
    if (($metrics['stale_locks'] ?? 0) > 0) {
        $result['alerts'][] = 'STALE_WORKER_LOCK';
    }

    $result['ok'] = $preflight['ready'] && $result['alerts'] === [];
    $result['ready_to_send'] = $result['ok'];
} catch (\Throwable $exception) {
    $result['database_error'] = 'DATABASE_OR_SCHEMA_CHECK_FAILED';
    $result['ready_to_send'] = false;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($result['ok'] ? 0 : 1);
