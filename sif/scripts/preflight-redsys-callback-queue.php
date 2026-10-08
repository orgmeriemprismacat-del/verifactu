<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$allowProductionWorker = filter_var(
    getenv('SIF_REDSYS_WORKER_ALLOW_PRODUCTION') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$checks = [
    'environment_safe_for_worker' => ($config['env'] ?? 'local') !== 'production' || $allowProductionWorker,
    'openssl_extension' => extension_loaded('openssl'),
    'pdo_mysql_extension' => extension_loaded('pdo_mysql'),
    'redsys_key_configured' => (string) ($config['redsys']['merchant_key'] ?? '') !== '',
    'worker_script_present' => is_file($baseDir . '/scripts/process-redsys-callback-queue.php'),
    'queue_health_verifier_present' => is_file(
        $baseDir . '/scripts/verify-redsys-callback-queue-health.php'
    ),
    'callback_evidence_verifier_present' => is_file(
        $baseDir . '/scripts/verify-redsys-callback-evidence.php'
    ),
    'systemd_service_template_present' => is_file(
        $baseDir . '/deploy/systemd/prisma-redsys-callback-worker.service.example'
    ),
    'systemd_timer_template_present' => is_file(
        $baseDir . '/deploy/systemd/prisma-redsys-callback-worker.timer.example'
    ),
    'legacy_db_configured' => (string) ($config['legacy_db']['dsn'] ?? '') !== '',
    'database_connectivity' => false,
    'legacy_database_connectivity' => false,
    'redsys_payment_intent' => false,
    'redsys_notifications' => false,
    'redsys_callback_queue' => false,
    'notification_outbox' => false,
    'factura' => false,
    'payment_transaction' => false,
    'payment_allocation' => false,
    'invoice_before_payment_coverage' => false,
    'invoice_origin_guard' => false,
    'enrollment_fund_movement' => false,
    'normalized_notification_columns' => false,
];
$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['database_connectivity'] = true;
    foreach ([
        'redsys_payment_intent',
        'redsys_notifications',
        'redsys_callback_queue',
        'notification_outbox',
        'factura',
        'payment_transaction',
        'payment_allocation',
        'invoice_before_payment_coverage',
        'invoice_origin_guard',
        'enrollment_fund_movement',
    ] as $table) {
        $stmt = $db->query('SHOW TABLES LIKE ' . $db->quote($table));
        $checks[$table] = $stmt !== false && $stmt->fetchColumn() !== false;
    }

    $stmt = $db->query("SHOW COLUMNS FROM redsys_notifications WHERE Field IN ('CURRENCY_CODE', 'TERMINAL', 'SIGNATURE_VERSION', 'PAYLOAD_HASH')");
    $checks['normalized_notification_columns'] = $stmt !== false && count($stmt->fetchAll()) === 4;
} catch (Throwable $exception) {
    $errors['database'] = 'SIF_DATABASE_CONNECTIVITY_FAILED';
}

try {
    ConnectionFactory::makeLegacy($config);
    $checks['legacy_database_connectivity'] = true;
} catch (Throwable $exception) {
    $errors['legacy_database'] = 'LEGACY_DATABASE_CONNECTIVITY_FAILED';
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = ['ok' => $failed === [], 'environment' => (string) ($config['env'] ?? 'local'), 'checks' => $checks];
if ($failed !== []) {
    $result['failed'] = $failed;
}
if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($result['ok'] ? 0 : 1);
