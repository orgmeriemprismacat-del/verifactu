<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));
$internalApi = (array) ($config['internal_api'] ?? []);
$payments = (array) ($config['payments'] ?? []);
$baseDir = dirname(__DIR__);

$checks = [
    'environment_not_production' => !in_array($env, ['production', 'prod'], true),
    'internal_api_key_configured' => trim((string) ($internalApi['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' => trim((string) ($internalApi['secret'] ?? '')) !== '',
    'bank_receipt_signed_path_configured' =>
        trim((string) ($internalApi['bank_receipt_signed_path'] ?? '')) !== '',
    'payment_reconcile_roles_configured' =>
        array_values(array_filter(array_map(
            static fn (mixed $role): string => trim((string) $role),
            (array) ($payments['reconcile_roles'] ?? [])
        ))) !== [],
    'bank_receipt_service_present' => is_file(
        $baseDir . '/src/Service/BankReceiptPaymentService.php'
    ),
    'bank_receipt_endpoint_present' => is_file(
        $baseDir . '/public/api/payments/bank-receipt.php'
    ),
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'payment_external_receipt_claim_table' => false,
    'payment_action_event_table' => false,
    'internal_api_request_table' => false,
    'payment_payload_hash_version_column' => false,
    'payment_bank_name_column' => false,
    'payment_provider_ref_column' => false,
];
$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'factura',
        'payment_transaction',
        'payment_allocation',
        'payment_external_receipt_claim',
        'payment_action_event',
        'internal_api_request',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($db, $table);
    }

    $columns = tableColumns($db, 'payment_transaction');
    $checks['payment_payload_hash_version_column'] =
        in_array('PAYLOAD_HASH_VERSION', $columns, true);
    $checks['payment_bank_name_column'] =
        in_array('BANK_NAME', $columns, true);
    $checks['payment_provider_ref_column'] =
        in_array('PROVIDER_REF', $columns, true);
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => $failed === [],
    'environment' => $env,
    'scope' => 'UC-022/UC-105 bank receipt technical preflight',
    'production_authorized' => false,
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
    $stmt = $db->prepare(
        'SELECT TABLE_NAME
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);

    return $stmt->fetchColumn() !== false;
}

function tableColumns(\PDO $db, string $table): array
{
    $stmt = $db->prepare(
        'SELECT COLUMN_NAME
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);

    return array_map(
        static fn (mixed $value): string => (string) $value,
        $stmt->fetchAll(\PDO::FETCH_COLUMN)
    );
}
