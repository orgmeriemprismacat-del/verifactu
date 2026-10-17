<?php

// This operator preflight belongs to the private PAY CLI, never to a public route.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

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
    'redsys_callback_queue_columns' => false,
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

    // A present table is not sufficient: a partial/obsolete schema cannot
    // execute the worker, reaper or inspection queries safely. Use the same
    // exact-schema/name rule as the table probe, without changing any data.
    $columnCheck = $db->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND BINARY TABLE_NAME = BINARY ?"
    );
    $requiredColumns = [
        'redsys_notifications' => [
            'CURRENCY_CODE', 'TERMINAL', 'SIGNATURE_VERSION', 'PAYLOAD_HASH',
        ],
        'redsys_callback_queue' => [
            'ID', 'UUID_JOB', 'NOTIFICATION_ID', 'UUID_INTENT', 'STATUS',
            'ATTEMPTS', 'AVAILABLE_AT', 'LOCKED_AT', 'LOCKED_BY', 'LAST_ERROR',
            'RESULT_JSON', 'UUID_FACTURA', 'UUID_PAYMENT', 'PROCESSED_AT',
            'CREATED_AT',
        ],
    ];
    foreach ($requiredColumns as $table => $required) {
        $columnCheck->execute([$table]);
        $existing = $columnCheck->fetchAll(\PDO::FETCH_COLUMN);
        $columnCheck->closeCursor();
        if (!is_array($existing)) {
            throw new \RuntimeException('REDSYS_PREFLIGHT_COLUMN_METADATA_UNAVAILABLE');
        }
        $checkName = $table === 'redsys_notifications'
            ? 'normalized_notification_columns' : 'redsys_callback_queue_columns';
        $checks[$checkName] = array_diff($required, $existing) === [];
    }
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
