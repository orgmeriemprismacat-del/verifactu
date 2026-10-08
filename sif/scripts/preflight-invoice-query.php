<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environmentRaw = getenv('SIF_ENV');
$environmentDeclared = $environmentRaw !== false
    && trim((string) $environmentRaw) !== '';
$environment = strtoupper(trim((string) ($config['env'] ?? 'local')));
$qualifiedEnvironment = in_array(
    $environment,
    ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'],
    true
);

$invoiceQuery = $config['invoice_query'] ?? [];
$internalApi = $config['internal_api'] ?? [];
$documents = $config['documents'] ?? [];

$fullRoles = cleanRoles((array) ($invoiceQuery['full_read_roles'] ?? []));
$minimalRoles = cleanRoles((array) ($invoiceQuery['minimal_read_roles'] ?? []));
$documentRoot = trim((string) ($documents['root'] ?? ''));
$resolvedDocumentRoot = $documentRoot !== '' ? realpath($documentRoot) : false;
$publicRoot = realpath(dirname(__DIR__) . '/public');
$maxResults = (int) ($invoiceQuery['max_results'] ?? 0);
$maxClockSkew = (int) ($internalApi['max_clock_skew_seconds'] ?? 0);
$replayRetention = (int) ($internalApi['replay_retention_seconds'] ?? 0);
$minimumReplayRetention = max(3600, max(30, min(900, $maxClockSkew)) * 4);
$checks = [
    'environment_declared' => $environmentDeclared,
    'environment_supported' => supportedEnvironment($environment),
    'php_openssl' => extension_loaded('openssl'),
    'php_pdo_mysql' => extension_loaded('pdo_mysql'),
    'invoice_full_read_roles_configured' => $fullRoles !== [],
    'invoice_read_roles_not_placeholders' => rolesAreConfigured($fullRoles, $minimalRoles),
    'invoice_read_roles_fit_audit_schema' => rolesFitAuditSchema($fullRoles, $minimalRoles),
    'invoice_any_read_role_configured' => $fullRoles !== [] || $minimalRoles !== [],
    'invoice_read_role_sets_disjoint' => array_intersect($fullRoles, $minimalRoles) === [],
    'invoice_query_max_results_valid' => $maxResults >= 1 && $maxResults <= 100,
    'internal_api_key_id_configured' => configuredValue((string) ($internalApi['key_id'] ?? '')),
    'internal_api_secret_configured' => configuredValue((string) ($internalApi['secret'] ?? '')),
    'internal_api_secret_strong' => strlen((string) ($internalApi['secret'] ?? '')) >= 32,
    'internal_api_clock_skew_valid' => $maxClockSkew >= 30 && $maxClockSkew <= 900,
    'internal_api_replay_retention_valid' => $replayRetention >= $minimumReplayRetention,
    'invoice_query_signed_path_configured' => trim((string) ($internalApi['signed_path'] ?? '')) !== '',
    'document_signed_path_configured' => trim((string) ($internalApi['document_signed_path'] ?? '')) !== '',
    'document_root_configured' => !$qualifiedEnvironment || $documentRoot !== '',
    'document_root_exists' => !$qualifiedEnvironment
        || ($resolvedDocumentRoot !== false && is_dir($resolvedDocumentRoot)),
    'document_root_readable' => !$qualifiedEnvironment
        || ($resolvedDocumentRoot !== false && is_readable($resolvedDocumentRoot)),
    'document_root_writable' => !$qualifiedEnvironment
        || ($resolvedDocumentRoot !== false && is_writable($resolvedDocumentRoot)),
    'document_root_outside_public_root' => !$qualifiedEnvironment
        || documentRootIsPrivate($resolvedDocumentRoot, $publicRoot),
    'document_max_bytes_valid' => (int) ($documents['max_bytes'] ?? 0) >= 1024,
    'sif_database_connectivity' => false,
    'factura_table' => false,
    'factura_linia_table' => false,
    'fact_rels_table' => false,
    'factura_rectificacio_table' => false,
    'payment_transaction_table' => false,
    'payment_allocation_table' => false,
    'factura_registres_table' => false,
    'factura_documents_table' => false,
    'fiscal_document_access_table' => false,
    'internal_api_request_table' => false,
    'internal_api_request_request_id_unique' => false,
    'factura_documents_hash_column' => false,
    'factura_documents_storage_ref_column' => false,
    'fact_rels_visible_alumne_column' => false,
    'rectification_original_column' => false,
    'rectification_rectifying_column' => false,
];

$errors = [];

try {
    $db = ConnectionFactory::make($config);
    $checks['sif_database_connectivity'] = true;

    foreach ([
        'factura',
        'factura_linia',
        'fact_rels',
        'factura_rectificacio',
        'payment_transaction',
        'payment_allocation',
        'factura_registres',
        'factura_documents',
        'fiscal_document_access',
        'internal_api_request',
    ] as $table) {
        $checks[$table . '_table'] = tableExists($db, $table);
    }

    if ($checks['internal_api_request_table']) {
        $checks['internal_api_request_request_id_unique'] = uniqueSingleColumnIndex(
            $db,
            'internal_api_request',
            'REQUEST_ID'
        );
    }
    if ($checks['factura_documents_table']) {
        $checks['factura_documents_hash_column'] = columnExists(
            $db,
            'factura_documents',
            'HASH_FITXER'
        );
        $checks['factura_documents_storage_ref_column'] = columnExists(
            $db,
            'factura_documents',
            'STORAGE_REF'
        );
    }
    if ($checks['fact_rels_table']) {
        $checks['fact_rels_visible_alumne_column'] = columnExists(
            $db,
            'fact_rels',
            'VISIBLE_ALUMNE'
        );
    }
    if ($checks['factura_rectificacio_table']) {
        $checks['rectification_original_column'] = columnExists(
            $db,
            'factura_rectificacio',
            'UUID_FACTURA_RECTIFICADA'
        );
        $checks['rectification_rectifying_column'] = columnExists(
            $db,
            'factura_rectificacio',
            'UUID_FACTURA_RECTIFICATIVA'
        );
    }
} catch (\Throwable $exception) {
    $errors['sif_database'] = $exception->getMessage();
}

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => $failed === [],
    'ready' => $failed === [],
    'scope' => 'uc-007-sif-readiness',
    'read_only' => true,
    'environment' => (string) ($config['env'] ?? 'local'),
    'qualified_environment' => $qualifiedEnvironment,
    'configured_role_counts' => [
        'full' => count($fullRoles),
        'minimal' => count($minimalRoles),
    ],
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

function supportedEnvironment(string $environment): bool
{
    return in_array(
        strtoupper(trim($environment)),
        [
            'LOCAL',
            'DEV',
            'DEVELOPMENT',
            'TEST',
            'PRE',
            'PREPROD',
            'PREPRODUCTION',
            'PROD',
            'PRODUCTION',
        ],
        true
    );
}

function cleanRoles(array $roles): array
{
    return array_values(array_unique(array_filter(
        array_map(
            static fn (mixed $role): string => strtoupper(trim((string) $role)),
            $roles
        ),
        static fn (string $role): bool => $role !== ''
    )));
}

function tableExists(\PDO $db, string $table): bool
{
    $statement = $db->prepare(
        'SELECT TABLE_NAME
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $statement->execute([$table]);

    return $statement->fetchColumn() !== false;
}



function columnExists(\PDO $db, string $table, string $column): bool
{
    $statement = $db->prepare(
        'SELECT COLUMN_NAME
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?'
    );
    $statement->execute([$table, $column]);

    return $statement->fetchColumn() !== false;
}

function uniqueSingleColumnIndex(\PDO $db, string $table, string $column): bool
{
    $statement = $db->prepare(
        'SELECT INDEX_NAME
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND NON_UNIQUE = 0
         GROUP BY INDEX_NAME
         HAVING COUNT(*) = 1
            AND MAX(CASE WHEN COLUMN_NAME = ? THEN 1 ELSE 0 END) = 1
         LIMIT 1'
    );
    $statement->execute([$table, $column]);

    return $statement->fetchColumn() !== false;
}


function configuredValue(string $value): bool
{
    $value = trim($value);

    return $value !== ''
        && preg_match('/^<.*>$/D', $value) !== 1;
}

function rolesFitAuditSchema(array $fullRoles, array $minimalRoles): bool
{
    foreach (array_merge($fullRoles, $minimalRoles) as $role) {
        if (mb_strlen((string) $role, 'UTF-8') > 80) {
            return false;
        }
    }

    return true;
}

function rolesAreConfigured(array $fullRoles, array $minimalRoles): bool
{
    foreach (array_merge($fullRoles, $minimalRoles) as $role) {
        if (!configuredValue((string) $role)) {
            return false;
        }
    }

    return true;
}


function documentRootIsPrivate(string|false $documentRoot, string|false $publicRoot): bool
{
    if ($documentRoot === false || $publicRoot === false) {
        return false;
    }

    $documentRoot = rtrim($documentRoot, DIRECTORY_SEPARATOR);
    $publicRoot = rtrim($publicRoot, DIRECTORY_SEPARATOR);

    return $documentRoot !== $publicRoot
        && !str_starts_with(
            $documentRoot . DIRECTORY_SEPARATOR,
            $publicRoot . DIRECTORY_SEPARATOR
        );
}
