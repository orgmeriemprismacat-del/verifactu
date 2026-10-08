<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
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
$queryEnabled = filter_var(
    getenv('SIF_UC007_QUERY_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$documentEnabled = filter_var(
    getenv('SIF_UC080_DOCUMENT_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

$documentRoot = trim((string) ($documents['root'] ?? ''));
$resolvedDocumentRoot = $documentRoot !== '' ? realpath($documentRoot) : false;
$maxResults = (int) ($invoiceQuery['max_results'] ?? 0);
$maxClockSkew = (int) ($internalApi['max_clock_skew_seconds'] ?? 0);
$invoiceApiUrl = trim((string) (getenv('SIF_INTERNAL_API_URL') ?: ''));
$documentApiUrl = trim((string) (getenv('SIF_INTERNAL_DOCUMENT_API_URL') ?: ''));
$allowedOrigins = array_values(array_filter(array_map(
    static fn (string $value): string => rtrim(trim($value), '/'),
    preg_split('/[;,]/', (string) (getenv('INTRANET_ALLOWED_ORIGINS') ?: '')) ?: []
)));

$checks = [
    'php_openssl' => extension_loaded('openssl'),
    'php_pdo_mysql' => extension_loaded('pdo_mysql'),
    'uc007_query_enabled' => !$qualifiedEnvironment || $queryEnabled,
    'uc080_document_enabled' => !$qualifiedEnvironment || $documentEnabled,
    'invoice_full_read_roles_configured' => $fullRoles !== [],
    'invoice_any_read_role_configured' => $fullRoles !== [] || $minimalRoles !== [],
    'invoice_read_role_sets_disjoint' => array_intersect($fullRoles, $minimalRoles) === [],
    'invoice_query_max_results_valid' => $maxResults >= 1 && $maxResults <= 100,
    'internal_api_key_id_configured' => trim((string) ($internalApi['key_id'] ?? '')) !== '',
    'internal_api_secret_configured' => (string) ($internalApi['secret'] ?? '') !== '',
    'internal_api_clock_skew_valid' => $maxClockSkew > 0 && $maxClockSkew <= 3600,
    'invoice_query_api_url_configured' => $invoiceApiUrl !== '',
    'invoice_query_api_url_secure' => secureInternalUrl($invoiceApiUrl, $qualifiedEnvironment),
    'document_api_url_configured' => $documentApiUrl !== '',
    'document_api_url_secure' => secureInternalUrl($documentApiUrl, $qualifiedEnvironment),
    'intranet_allowed_origins_configured' => !$qualifiedEnvironment || $allowedOrigins !== [],
    'intranet_allowed_origins_secure' => !$qualifiedEnvironment
        || ($allowedOrigins !== [] && allOriginsHttps($allowedOrigins)),
    'invoice_query_signed_path_configured' => trim((string) ($internalApi['signed_path'] ?? '')) !== '',
    'document_signed_path_configured' => trim((string) ($internalApi['document_signed_path'] ?? '')) !== '',
    'document_root_configured' => !$qualifiedEnvironment || $documentRoot !== '',
    'document_root_exists' => !$qualifiedEnvironment
        || ($resolvedDocumentRoot !== false && is_dir($resolvedDocumentRoot)),
    'document_root_readable' => !$qualifiedEnvironment
        || ($resolvedDocumentRoot !== false && is_readable($resolvedDocumentRoot)),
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
        $checks['internal_api_request_request_id_unique'] = uniqueIndexCoversColumn(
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
    'environment' => (string) ($config['env'] ?? 'local'),
    'qualified_environment' => $qualifiedEnvironment,
    'feature_flags' => [
        'uc007_query_enabled' => $queryEnabled,
        'uc080_document_enabled' => $documentEnabled,
    ],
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


function secureInternalUrl(string $url, bool $qualifiedEnvironment): bool
{
    if ($url === '') {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
        return false;
    }

    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);

    if ($scheme === 'https') {
        return true;
    }

    if ($qualifiedEnvironment) {
        return false;
    }

    $allowLocalHttp = filter_var(
        getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );

    return $allowLocalHttp
        && $scheme === 'http'
        && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
}

function allOriginsHttps(array $origins): bool
{
    foreach ($origins as $origin) {
        $parts = parse_url($origin);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || trim((string) ($parts['host'] ?? '')) === ''
        ) {
            return false;
        }
    }

    return true;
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

function uniqueIndexCoversColumn(\PDO $db, string $table, string $column): bool
{
    $statement = $db->prepare(
        'SELECT INDEX_NAME
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
           AND NON_UNIQUE = 0
         LIMIT 1'
    );
    $statement->execute([$table, $column]);

    return $statement->fetchColumn() !== false;
}
