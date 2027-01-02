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
    'redsys_payment_intent_revocation' => false,
    'redsys_notifications' => false,
    'redsys_callback_queue' => false,
    'redsys_signed_callback_evidence' => false,
    'notification_outbox' => false,
    'normalized_notification_columns' => false,
    'redsys_payment_intent_columns' => false,
    'redsys_signed_callback_evidence_columns' => false,
    'redsys_callback_queue_columns' => false,
    'redsys_payment_intent_revocation_columns' => false,
    'redsys_callback_queue_unique_notification' => false,
    'redsys_callback_queue_due_index' => false,
    'redsys_payment_intent_unique_order' => false,
    'redsys_notifications_unique_order' => false,
    'redsys_signed_evidence_unique_order_hash' => false,
    'redsys_callback_queue_fk_notification' => false,
    'redsys_callback_queue_fk_intent' => false,
];
$errors = [];
foreach (\Prisma\Sif\Database\HistoricalFiscalSchemaPreflight::diagnosticKeys() as $key) $checks[$key] = false;
foreach (\Prisma\Sif\Database\HistoricalFiscalSchemaPreflight::CORE as $name) $checks['core_'.$name] = false;

try {
    $db = ConnectionFactory::make($config);
    $checks['database_connectivity'] = true;
    $checks = array_replace($checks, \Prisma\Sif\Database\HistoricalFiscalSchemaPreflight::inspect($db, true));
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
    foreach (['redsys_payment_intent', 'redsys_payment_intent_revocation', 'redsys_notifications', 'redsys_callback_queue', 'redsys_signed_callback_evidence', 'notification_outbox'] as $table) {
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
        // claimNext/claimByDsOrder read these frozen intent fields and the
        // signed-custody guard checks STATUS before any economic effect.
        'redsys_payment_intent' => [
            'UUID_INTENT', 'DS_ORDER', 'SOURCE_TYPE', 'SOURCE_ID',
            'SNAPSHOT_JSON', 'STATUS',
        ],
        // assertWorkerMaySettle() always LEFT JOINs this table; checking only
        // the five original queue tables could wrongly report preflight ready.
        'redsys_payment_intent_revocation' => ['UUID_INTENT'],
        'redsys_notifications' => [
            'ID', 'DS_ORDER', 'IMPORT', 'RESPONSE_CODE', 'STATUS',
            'SIGNATURE_VALID', 'CURRENCY_CODE', 'TERMINAL',
            'SIGNATURE_VERSION', 'PAYLOAD_HASH',
        ],
        'redsys_callback_queue' => [
            'ID', 'UUID_JOB', 'NOTIFICATION_ID', 'UUID_INTENT', 'STATUS',
            'ATTEMPTS', 'AVAILABLE_AT', 'LOCKED_AT', 'LOCKED_BY', 'LAST_ERROR',
            'RESULT_JSON', 'UUID_FACTURA', 'UUID_PAYMENT', 'PROCESSED_AT',
            'CREATED_AT',
        ],
        // The custody ledger is queried by DS_ORDER and validated against
        // the signed bank notification before processing queued effects.
        'redsys_signed_callback_evidence' => [
            'DS_ORDER', 'PAYLOAD_HASH', 'IMPORT', 'RESPONSE_CODE', 'STATUS',
        ],
    ];
    foreach ($requiredColumns as $table => $required) {
        $columnCheck->execute([$table]);
        $existing = $columnCheck->fetchAll(\PDO::FETCH_COLUMN);
        $columnCheck->closeCursor();
        if (!is_array($existing)) {
            throw new \RuntimeException('REDSYS_PREFLIGHT_COLUMN_METADATA_UNAVAILABLE');
        }
        $checkName = match ($table) {
            'redsys_payment_intent' => 'redsys_payment_intent_columns',
            'redsys_payment_intent_revocation' => 'redsys_payment_intent_revocation_columns',
            'redsys_notifications' => 'normalized_notification_columns',
            'redsys_signed_callback_evidence' => 'redsys_signed_callback_evidence_columns',
            default => 'redsys_callback_queue_columns',
        };
        $checks[$checkName] = array_diff($required, $existing) === [];
    }

    // Queue correctness depends on one job per notification; prompt claiming
    // depends on an ordered STATUS/AVAILABLE_AT index. Validate the migration
    // contract, not an index name, using read-only information_schema metadata.
    $indexCheck = $db->prepare(
        "SELECT INDEX_NAME, MIN(NON_UNIQUE) AS IS_NON_UNIQUE,
                GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS INDEX_COLUMNS
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND BINARY TABLE_NAME = BINARY ?
         GROUP BY INDEX_NAME"
    );
    // These exact UNIQUE constraints prevent two logical jobs or two
    // competing bank/custody identities for one signed DS_ORDER. The index
    // name is not authoritative; its ordered columns and uniqueness are.
    $requiredUnique = [
        'redsys_callback_queue' => [
            'columns' => ['NOTIFICATION_ID'],
            'check' => 'redsys_callback_queue_unique_notification',
        ],
        'redsys_payment_intent' => [
            'columns' => ['DS_ORDER'],
            'check' => 'redsys_payment_intent_unique_order',
        ],
        'redsys_notifications' => [
            'columns' => ['DS_ORDER'],
            'check' => 'redsys_notifications_unique_order',
        ],
        'redsys_signed_callback_evidence' => [
            'columns' => ['DS_ORDER', 'PAYLOAD_HASH'],
            'check' => 'redsys_signed_evidence_unique_order_hash',
        ],
    ];
    foreach ($requiredUnique as $table => $spec) {
        $indexCheck->execute([$table]);
        $indexes = $indexCheck->fetchAll(\PDO::FETCH_ASSOC);
        $indexCheck->closeCursor();
        if (!is_array($indexes)) {
            throw new \RuntimeException('REDSYS_PREFLIGHT_INDEX_METADATA_UNAVAILABLE');
        }
        foreach ($indexes as $index) {
            $columns = explode(',', (string) ($index['INDEX_COLUMNS'] ?? ''));
            if ($columns === $spec['columns'] && (int) ($index['IS_NON_UNIQUE'] ?? 1) === 0) {
                $checks[$spec['check']] = true;
            }
            if ($table === 'redsys_callback_queue'
                && array_slice($columns, 0, 2) === ['STATUS', 'AVAILABLE_AT']
            ) {
                $checks['redsys_callback_queue_due_index'] = true;
            }
        }
    }

    // Both references are structural guards against orphan jobs, not
    // assertions that any callback has been fiscally or academically settled.
    $foreignKeyCheck = $db->prepare(
        "SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND BINARY TABLE_NAME = BINARY ?
           AND REFERENCED_TABLE_SCHEMA = DATABASE()"
    );
    $foreignKeyCheck->execute(['redsys_callback_queue']);
    $references = $foreignKeyCheck->fetchAll(\PDO::FETCH_ASSOC);
    $foreignKeyCheck->closeCursor();
    if (!is_array($references)) {
        throw new \RuntimeException('REDSYS_PREFLIGHT_FOREIGN_KEY_METADATA_UNAVAILABLE');
    }
    foreach ($references as $reference) {
        if (($reference['COLUMN_NAME'] ?? null) === 'NOTIFICATION_ID'
            && ($reference['REFERENCED_TABLE_NAME'] ?? null) === 'redsys_notifications'
            && ($reference['REFERENCED_COLUMN_NAME'] ?? null) === 'ID'
        ) {
            $checks['redsys_callback_queue_fk_notification'] = true;
        }
        if (($reference['COLUMN_NAME'] ?? null) === 'UUID_INTENT'
            && ($reference['REFERENCED_TABLE_NAME'] ?? null) === 'redsys_payment_intent'
            && ($reference['REFERENCED_COLUMN_NAME'] ?? null) === 'UUID_INTENT'
        ) {
            $checks['redsys_callback_queue_fk_intent'] = true;
        }
    }
} catch (Throwable $exception) {
    $errors['database'] = 'SIF_DATABASE_CONNECTIVITY_FAILED';
}

try {
    $reader = ConnectionFactory::makeCronWebReader($config);
    $checks['legacy_database_connectivity'] = true;
} catch (Throwable $exception) {
    $errors['legacy_database'] = 'LEGACY_DATABASE_CONNECTIVITY_FAILED';
}

if (\Prisma\Sif\Database\RedsysProductionWriters::requested($config)) {
    $writerChecks = \Prisma\Sif\Database\RedsysProductionWriters::checks($config);
    $checks['production_web_writers'] = false;
    if (isset($reader, $db)) {
        try {
            \Prisma\Sif\Database\RedsysProductionWriters::open($config, $reader, $db, $writerChecks);
            $checks['production_web_writers'] = true;
        } catch (Throwable) {
            $errors['production_web_writers'] = 'REDSYS_WEB_WRITERS_NOT_READY';
        }
    }
    $checks += $writerChecks;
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
