<?php

use Prisma\Sif\Database\ConnectionFactory;

$baseDir = dirname(__DIR__);
try {
    require $baseDir . '/src/autoload.php';
    $config = require $baseDir . '/config/sif.php';
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'read_only' => true,
        'environment' => null,
        'checks' => [],
        'failed' => ['runtime_configuration'],
        'errors' => ['runtime_configuration' => 'REDSYS_CALLBACK_QUEUE_PREFLIGHT_FAILED'],
        'error' => 'REDSYS_CALLBACK_QUEUE_PREFLIGHT_FAILED',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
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
    'legacy_db_configured' => (string) ($config['legacy_db']['dsn'] ?? '') !== '',
    'database_connectivity' => false,
    'legacy_database_connectivity' => false,
    'redsys_payment_intent' => false,
    'redsys_notifications' => false,
    'redsys_callback_queue' => false,
    'redsys_signed_callback_evidence' => false,
    'notification_outbox' => false,
    'normalized_notification_columns' => false,
];
$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['database_connectivity'] = true;
    // SHOW TABLES LIKE is not an exact identity check: each underscore in
    // our table names is a LIKE wildcard. A similarly named table could make
    // this operational preflight falsely report a missing SIF table as ready.
    $tableCheck = $db->prepare(
        "SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND BINARY TABLE_NAME = BINARY ?
           AND TABLE_TYPE = 'BASE TABLE'
         LIMIT 1"
    );
    foreach (['redsys_payment_intent', 'redsys_notifications', 'redsys_callback_queue', 'redsys_signed_callback_evidence', 'notification_outbox'] as $table) {
        $tableCheck->execute([$table]);
        $checks[$table] = $tableCheck->fetchColumn() !== false;
        $tableCheck->closeCursor();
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
$result = ['ok' => $failed === [], 'read_only' => true, 'environment' => (string) ($config['env'] ?? 'local'), 'checks' => $checks];
if ($failed !== []) {
    $result['failed'] = $failed;
}
if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($result['ok'] ? 0 : 1);
