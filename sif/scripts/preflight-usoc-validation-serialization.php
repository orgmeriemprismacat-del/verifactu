<?php

declare(strict_types=1);

/**
 * UC-019/020: read-only readiness check before serializing USOC decisions.
 * Does not create, alter, delete, lock or repair database rows.
 */

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\UsocValidationSerializationSchemaInspector;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$checks = [
    'pdo_mysql_available' => extension_loaded('pdo_mysql'),
    'sif_database_connected' => false,
    'mysql_8_or_9' => false,
    'validation_decision_table_exists' => false,
    'no_duplicate_requested_inscriptions' => false,
];
$pending = null;
$duplicates = null;
$indexReady = false;
$schemaState = null;
$failure = null;

try {
    if (!$checks['pdo_mysql_available']) {
        throw new RuntimeException('PDO_MYSQL_EXTENSION_MISSING');
    }

    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $checks['sif_database_connected'] = (int) $db->query('SELECT 1')->fetchColumn() === 1;

    $version = (string) $db->query('SELECT VERSION()')->fetchColumn();
    $checks['mysql_8_or_9'] = preg_match('/^[89]\.\d+\./', $version) === 1
        && stripos($version, 'mariadb') === false;

    $stmt = $db->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usoc_validation_decision'"
    );
    $checks['validation_decision_table_exists'] = (int) $stmt->fetchColumn() === 1;

    if ($checks['validation_decision_table_exists']) {
        $pending = (int) $db->query(
            "SELECT COUNT(*) FROM usoc_validation_decision WHERE STATE = 'REQUESTED'"
        )->fetchColumn();
        $duplicates = (int) $db->query(
            "SELECT COUNT(*) FROM (
                SELECT ID_INSC
                FROM usoc_validation_decision
                WHERE STATE = 'REQUESTED'
                GROUP BY ID_INSC
                HAVING COUNT(*) > 1
            ) AS duplicated_inscriptions"
        )->fetchColumn();
        $checks['no_duplicate_requested_inscriptions'] = $duplicates === 0;

        $schemaState = (new UsocValidationSerializationSchemaInspector())->inspect($db);
        $indexReady = $schemaState['ready'];
        // A wholly absent contract is pending migration; a partial or invalid
        // physical contract requires explicit reconciliation, not another ALTER.
        $checks['serialization_schema_consistent'] = $schemaState['ready']
            || (!$schemaState['index_present'] && !$schemaState['column_present']);
    }
} catch (Throwable $exception) {
    // Do not include DSN, SQL errors or connection credentials in logs.
    $failure = $exception instanceof RuntimeException
        && $exception->getMessage() === 'PDO_MYSQL_EXTENSION_MISSING'
        ? 'PDO_MYSQL_EXTENSION_MISSING'
        : 'DATABASE_PREFLIGHT_FAILED';
}

$ok = $failure === null && !in_array(false, $checks, true);
$result = [
    'ok' => $ok,
    'read_only' => true,
    'checks' => $checks,
    'requested_decisions' => $pending,
    'inscriptions_with_multiple_requested_decisions' => $duplicates,
    'unique_active_inscription_index_present' => $schemaState['index_ready'] ?? false,
    'active_inscription_generated_column_valid' => $schemaState['column_ready'] ?? false,
    'serialization_schema_ready' => $indexReady,
    'migration_can_be_considered' => $ok && !$indexReady,
    'migration_already_indexed' => $ok && $indexReady,
    // A SELECT-only snapshot is not a lock: writers could race the ALTER TABLE.
    // Operations must separately prove writers are quiesced before any DDL.
    'writers_quiesced_and_verified' => false,
    'authorized_to_execute_migration' => false,
    'runtime_and_concurrency_tests_passed' => false,
];
if ($failure !== null) {
    $result['failure'] = $failure;
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($ok ? 0 : ($duplicates !== null && $duplicates > 0 ? 2 : 1));
