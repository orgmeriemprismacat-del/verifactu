<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));
$internalApi = (array) ($config['internal_api'] ?? []);
$claimPayments = (array) ($config['claim_payments'] ?? []);

$checks = [
    'environment_not_production' => !in_array($env, ['production', 'prod'], true),
    'internal_api_key_configured' => trim((string) ($internalApi['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' => trim((string) ($internalApi['secret'] ?? '')) !== '',
    'claim_payment_signed_path_configured' =>
        trim((string) ($internalApi['claim_payment_signed_path'] ?? '')) !== '',
    'claim_payment_manage_roles_configured' =>
        array_values(array_filter(array_map(
            static fn (mixed $role): string => trim((string) $role),
            (array) ($claimPayments['manage_roles'] ?? [])
        ))) !== [],
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'fact_rels_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'payment_external_receipt_claim_table' => false,
    'payment_action_event_table' => false,
    'internal_api_request_table' => false,
    'invoice_claim_columns' => false,
    'fact_rels_claim_columns' => false,
    'payment_receipt_columns' => false,
    'payment_allocation_claim_columns' => false,
    'payment_external_receipt_claim_columns' => false,
    'payment_action_audit_columns' => false,
    'internal_api_request_columns' => false,
    'payment_payload_hash_version_column' => false,
    'fiscal_chain_state_seeded' => false,
    'legacy_database_config_separate' =>
        trim((string) ($config['legacy_db']['dsn'] ?? '')) !== ''
        && trim((string) ($config['legacy_db']['dsn'] ?? ''))
            !== trim((string) ($config['db']['dsn'] ?? '')),
    'legacy_database_connectivity' => false,
    'legacy_inscripcions_table' => false,
    'legacy_claim_payment_columns' => false,
];
$errors = [];

try {
    $sifDb = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'factura',
        'fact_rels',
        'payment_transaction',
        'payment_allocation',
        'payment_external_receipt_claim',
        'payment_action_event',
        'internal_api_request',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($sifDb, $table);
    }

    $checks['invoice_claim_columns'] = columnsExist(
        $sifDb,
        'factura',
        ['UUID_FACTURA', 'NUM_VISIBLE', 'TOTAL', 'ESTAT_FACTURA', 'ESTAT_COBRAMENT']
    );
    $checks['fact_rels_claim_columns'] = columnsExist(
        $sifDb,
        'fact_rels',
        ['UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE', 'IDPAG']
    );
    $checks['payment_receipt_columns'] = columnsExist(
        $sifDb,
        'payment_transaction',
        [
            'UUID_PAYMENT',
            'IDEMPOTENCY_KEY',
            'TIPUS_MOVIMENT',
            'IMPORT',
            'DATA_MOVIMENT',
            'PROVIDER_REF',
            'DS_ORDER',
            'IDPAG',
            'REFERENCIA_BANCARIA',
            'PAYLOAD_HASH',
            'PAYLOAD_HASH_VERSION',
            'ESTAT',
        ]
    );
    $checks['payment_allocation_claim_columns'] = columnsExist(
        $sifDb,
        'payment_allocation',
        ['ID', 'UUID_PAYMENT', 'UUID_FACTURA', 'IMPORT_ASSIGNAT', 'TIPUS_ASSIGNACIO']
    );
    $checks['payment_external_receipt_claim_columns'] = columnsExist(
        $sifDb,
        'payment_external_receipt_claim',
        ['RECEIPT_KEY', 'RECEIPT_TYPE', 'RECEIPT_VALUE', 'UUID_PAYMENT']
    );
    $checks['payment_action_audit_columns'] = columnsExist(
        $sifDb,
        'payment_action_event',
        [
            'UUID_PAYMENT',
            'PAYMENT_IDEMPOTENCY_KEY',
            'REQUEST_ID',
            'CORRELATION_ID',
            'ACTION',
            'RESULT',
            'IS_TERMINAL',
            'SOURCE_CHANNEL',
            'ACTOR_ID',
            'ACTOR_ROLE',
            'CHANGESET_JSON',
            'ERROR_CODE',
            'OCCURRED_AT',
        ]
    );
    $checks['internal_api_request_columns'] = columnsExist(
        $sifDb,
        'internal_api_request',
        ['REQUEST_ID', 'KEY_ID', 'REQUESTED_AT']
    );
    $checks['payment_payload_hash_version_column'] = columnExists(
        $sifDb,
        'payment_transaction',
        'PAYLOAD_HASH_VERSION'
    );
    $checks['fiscal_chain_state_seeded'] = rowExists(
        $sifDb,
        'SELECT COUNT(*) FROM fiscal_chain_state WHERE ID = 1'
    );
} catch (\Throwable $exception) {
    $errors['sif_database'] = safeError($exception);
}

try {
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $checks['legacy_database_connectivity'] = true;
    $checks['legacy_inscripcions_table'] = tableExists($legacyDb, 'inscripcions');

    if ($checks['legacy_inscripcions_table']) {
        $requiredLegacyColumns = [
            'ID',
            'IDPAG',
            'A_PAGAR',
            'PAGAMENT',
            'DATA PAG',
            'INSC CURS',
            'OBSERVACIONS',
        ];
        $available = tableColumns($legacyDb, 'inscripcions');
        $checks['legacy_claim_payment_columns'] =
            array_diff($requiredLegacyColumns, $available) === [];
    }
} catch (\Throwable $exception) {
    $errors['legacy_database'] = safeError($exception);
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => $failed === [],
    'environment' => $env,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}
if ($errors !== []) {
    $result['errors'] = $errors;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);

function tableExists(\PDO $db, string $table): bool
{
    $stmt = $db->query('SHOW TABLES LIKE ' . $db->quote($table));

    return $stmt !== false && $stmt->fetchColumn() !== false;
}

function columnExists(\PDO $db, string $table, string $column): bool
{
    return in_array($column, tableColumns($db, $table), true);
}

function columnsExist(\PDO $db, string $table, array $required): bool
{
    $available = tableColumns($db, $table);

    return array_diff($required, $available) === [];
}

function tableColumns(\PDO $db, string $table): array
{
    if (preg_match('/^[A-Za-z0-9_]+$/D', $table) !== 1) {
        throw new \InvalidArgumentException('Invalid table name');
    }

    $stmt = $db->query('SHOW COLUMNS FROM ' . $table);
    if ($stmt === false) {
        return [];
    }

    $columns = [];
    while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
        $field = trim((string) ($row['Field'] ?? ''));
        if ($field !== '') {
            $columns[] = $field;
        }
    }

    return $columns;
}

function rowExists(\PDO $db, string $sql): bool
{
    $stmt = $db->query($sql);

    return $stmt !== false && (int) $stmt->fetchColumn() === 1;
}

function safeError(\Throwable $exception): string
{
    $message = trim($exception->getMessage());

    // Do not echo DSNs, usernames, passwords, secrets or driver details from
    // exception messages in validation evidence.
    return $message === '' ? $exception::class : $exception::class . ': configuration/connectivity check failed';
}
