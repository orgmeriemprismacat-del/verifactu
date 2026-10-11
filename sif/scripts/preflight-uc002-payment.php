<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));
$internalApi = (array) ($config['internal_api'] ?? []);
$payments = (array) ($config['payments'] ?? []);

$roles = array_values(array_filter(array_map(
    static fn (mixed $role): string => strtoupper(trim((string) $role)),
    (array) ($payments['write_roles'] ?? [])
)));

$checks = [
    'environment_is_validation' => in_array($env, ['test', 'testing', 'pre', 'preproduction'], true),
    'php_pdo_mysql' => extension_loaded('pdo_mysql'),
    'php_openssl' => extension_loaded('openssl'),
    'php_mbstring' => extension_loaded('mbstring'),
    'internal_api_key_id_configured' =>
        trim((string) ($internalApi['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' =>
        (string) ($internalApi['secret'] ?? '') !== '',
    'payment_signed_path_configured' =>
        trim((string) ($internalApi['payment_signed_path'] ?? '')) !== '',
    'payment_write_roles_configured' => $roles !== [],
    'database_connectivity' => false,
    'schema_verified' => false,
    'fiscal_chain_state_seeded' => false,
];

foreach ([
    'factura',
    'factura_linia',
    'fact_rels',
    'factura_registres',
    'payment_transaction',
    'payment_allocation',
    'payment_external_receipt_claim',
    'internal_api_request',
    'payment_action_event',
    'enrollment_fund_movement',
] as $table) {
    $checks[$table . '_table'] = false;
}

$checks['payment_idempotency_single_column_unique'] = false;
$checks['external_receipt_key_single_column_unique'] = false;
$checks['external_receipt_claim_unique_key'] = false;
$checks['external_receipt_claim_delete_cascade'] = false;
$checks['enrollment_fund_idempotency_unique_key'] = false;

$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['database_connectivity'] = true;

    $schemaChecks = (new MigrationRunner(dirname(__DIR__) . '/database'))->inspect($db);
    $checks['schema_verified'] = !in_array(false, $schemaChecks, true);

    foreach ([
        'factura',
        'factura_linia',
        'fact_rels',
        'factura_registres',
        'payment_transaction',
        'payment_allocation',
        'payment_external_receipt_claim',
        'internal_api_request',
        'payment_action_event',
        'enrollment_fund_movement',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($db, $table);
    }

    if (tableExists($db, 'fiscal_chain_state')) {
        $checks['fiscal_chain_state_seeded'] = rowExists(
            $db,
            'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
        );
    }

    if ($checks['payment_transaction_table']) {
        $checks['payment_idempotency_single_column_unique'] = singleColumnUniqueIndexExists(
            $db,
            'payment_transaction',
            'IDEMPOTENCY_KEY'
        );
    }

    if ($checks['payment_external_receipt_claim_table']) {
        $checks['external_receipt_key_single_column_unique'] = singleColumnUniqueIndexExists(
            $db,
            'payment_external_receipt_claim',
            'RECEIPT_KEY'
        );
        $checks['external_receipt_claim_unique_key'] = exactUniqueIndexColumnsExist(
            $db,
            'payment_external_receipt_claim',
            'uq_payment_external_receipt_type_value',
            ['RECEIPT_TYPE', 'RECEIPT_VALUE']
        );
        $checks['external_receipt_claim_delete_cascade'] = cascadeForeignKeyExists(
            $db,
            'payment_external_receipt_claim',
            'fk_payment_external_receipt_payment'
        );
    }

    if ($checks['enrollment_fund_movement_table']) {
        $checks['enrollment_fund_idempotency_unique_key'] = singleColumnUniqueIndexExists(
            $db,
            'enrollment_fund_movement',
            'IDEMPOTENCY_KEY'
        );
    }
} catch (\Throwable $exception) {
    $errors['database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));

$output = [
    'ok' => $failed === [],
    'evidence_type' => 'UC002_PREFLIGHT',
    'environment' => $env,
    'checks' => $checks,
    'payment_roles' => $roles,
    'payment_signed_path' => (string) ($internalApi['payment_signed_path'] ?? ''),
];

if ($failed !== []) {
    $output['failed'] = $failed;
}
if ($errors !== []) {
    $output['errors'] = $errors;
}

echo json_encode(
    $output,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);

function tableExists(\PDO $db, string $table): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);

    return (int) $stmt->fetchColumn() === 1;
}

function rowExists(\PDO $db, string $sql): bool
{
    $stmt = $db->query($sql);

    return $stmt !== false && (int) $stmt->fetchColumn() === 1;
}

function uniqueIndexExists(\PDO $db, string $table, string $indexOrColumn): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND NON_UNIQUE = 0
           AND (INDEX_NAME = ? OR COLUMN_NAME = ?)'
    );
    $stmt->execute([$table, $indexOrColumn, $indexOrColumn]);

    return (int) $stmt->fetchColumn() > 0;
}

/**
 * A composite UNIQUE (a, b) does not prevent duplicate values of a alone.
 * Payment identities and fund idempotency each require single-column UNIQUE.
 */
function singleColumnUniqueIndexExists(\PDO $db, string $table, string $column): bool
{
    $stmt = $db->prepare(
        'SELECT INDEX_NAME
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND NON_UNIQUE = 0
         GROUP BY INDEX_NAME
         HAVING COUNT(*) = 1
            AND MAX(COLUMN_NAME) = ?'
    );
    $stmt->execute([$table, $column]);

    return $stmt->fetchColumn() !== false;
}

/** Confirm the exact ordered columns of the external receipt identity key. */
function exactUniqueIndexColumnsExist(
    \PDO $db,
    string $table,
    string $index,
    array $expectedColumns
): bool {
    $stmt = $db->prepare(
        'SELECT COLUMN_NAME
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND INDEX_NAME = ?
           AND NON_UNIQUE = 0
         ORDER BY SEQ_IN_INDEX'
    );
    $stmt->execute([$table, $index]);

    return $stmt->fetchAll(\PDO::FETCH_COLUMN) === $expectedColumns;
}

function cascadeForeignKeyExists(
    \PDO $db,
    string $table,
    string $constraint
): bool {
    $stmt = $db->prepare(
        'SELECT DELETE_RULE
         FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND CONSTRAINT_NAME = ?'
    );
    $stmt->execute([$table, $constraint]);

    return strtoupper((string) $stmt->fetchColumn()) === 'CASCADE';
}
