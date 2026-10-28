<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-007 configuration/schema inventory, without invoice reads or writes.
 * Adapted from preflight-invoice-query.php in #219 at 76b56becc96be1188cefa5aae77256a5b5f7f654.
 * A passing inventory is never authentication, UC-080 custody QA or release approval.
 */
final class InvoiceQueryReadinessInspector
{
    // Current InvoiceReadRepository/InvoiceQueryService and anti-replay contract.
    // Documents are inspected only as query metadata, never as stored bytes.
    private const COLUMNS = [
        'factura' => ['UUID_FACTURA', 'NUM_VISIBLE', 'TIPUS_SERIE', 'ANY_FACT', 'NUM_SEQ',
            'TIPUS_FACTURA', 'DATA_EMISSIO', 'DATA_OPERACIO', 'EMESA_ABANS_COBRAMENT', 'E_FACT',
            'ESTAT_FACTURA', 'ESTAT_COBRAMENT', 'ESTAT_AEAT', 'BILLING_NOM_RAO', 'BILLING_NIF_CIF',
            'BILLING_ADRECA', 'BILLING_CP', 'BILLING_POBLACIO', 'BILLING_PROVINCIA', 'BILLING_PAIS',
            'BILLING_EMAIL', 'IMPORT_BASE', 'DESC_IMPORT', 'BASE_IMPOSABLE', 'IVA_REGIM', 'IVA_PCT',
            'IVA_IMPORT', 'TOTAL', 'SOURCE_CHANNEL', 'CREATED_BY', 'CREATED_AT'],
        'factura_linia' => ['ID', 'UUID_FACTURA', 'ORDRE', 'CONCEPTE', 'DETALL', 'QUANTITAT', 'TOTAL'],
        'fact_rels' => ['ID', 'UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID',
            'RELATION_TYPE', 'ID_FACTURA_LINIA', 'IDPAG', 'DS_ORDER', 'VISIBLE_ALUMNE', 'CREATED_AT'],
        'factura_rectificacio' => ['ID', 'UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA',
            'MOTIU', 'MODE_RECTIFICACIO', 'DETAILS', 'CREATED_AT'],
        'payment_transaction' => ['UUID_PAYMENT', 'TIPUS_MOVIMENT', 'METODE', 'SOURCE_CHANNEL',
            'IMPORT', 'DATA_MOVIMENT', 'PROVIDER_REF', 'DS_ORDER', 'IDPAG', 'REFERENCIA_BANCARIA',
            'BANK_NAME', 'ESTAT'],
        'payment_allocation' => ['ID', 'UUID_PAYMENT', 'UUID_FACTURA', 'IMPORT_ASSIGNAT',
            'TIPUS_ASSIGNACIO', 'CREATED_AT'],
        'factura_registres' => ['ID', 'UUID_FACTURA', 'FISCAL_ORDER', 'TIPUS_REGISTRE',
            'ESTAT_AEAT', 'DATE_CREATED', 'DATE_SENT'],
        'sif_audit_event' => ['ID', 'UUID_EVENT', 'RESULT', 'REASON_CODE', 'CHANGESET_JSON',
            'OCCURRED_AT', 'RECORDED_AT', 'ACTION', 'RESOURCE_TYPE', 'RESOURCE_ID'],
        'factura_documents' => ['ID', 'UUID_FACTURA', 'TIPUS', 'ESTAT', 'CREATED_AT'],
        'document_job' => ['ID', 'UUID_JOB', 'UUID_FACTURA', 'DOCUMENT_TYPE', 'GENERATOR_VERSION',
            'STATUS', 'ATTEMPTS', 'MAX_ATTEMPTS', 'NEXT_ATTEMPT_AT', 'FACTURA_DOCUMENT_ID',
            'OUTPUT_HASH', 'CREATED_AT', 'FINISHED_AT'],
        'internal_api_request' => ['REQUEST_ID', 'KEY_ID', 'ACTOR_ID', 'ACTOR_ROLES',
            'HTTP_METHOD', 'REQUEST_PATH', 'BODY_HASH', 'REQUESTED_AT'],
    ];

    /** @return array<string,mixed> A redacted report; never includes input values or errors. */
    public function inspect(array $config, bool $environmentDeclared, ?\PDO $db = null): array
    {
        $query = is_array($config['invoice_query'] ?? null) ? $config['invoice_query'] : [];
        $api = is_array($config['internal_api'] ?? null) ? $config['internal_api'] : [];
        // Match the configuration boundary's normalization, without inventing aliases.
        $environment = is_string($config['env'] ?? null) ? strtolower(trim($config['env'])) : null;
        $supportedEnvironment = is_string($environment)
            && in_array($environment, ['local', 'development', 'test', 'preproduction', 'production'], true);
        $full = $this->roles($query['full_read_roles'] ?? []);
        $minimal = $this->roles($query['minimal_read_roles'] ?? []);
        $maxResults = $query['max_results'] ?? null;
        $skew = $api['max_clock_skew_seconds'] ?? null;
        // internal_api_request.KEY_ID is VARCHAR(80), REQUEST_PATH VARCHAR(255),
        // both utf8mb4. Authenticator/client trim these configured values.
        $key = $this->configuredText($api['key_id'] ?? null, 80);
        $secret = $api['secret'] ?? null;
        $checks = [
            'environment_declared' => $environmentDeclared,
            'environment_supported' => $supportedEnvironment,
            'php_pdo_mysql' => extension_loaded('pdo_mysql'),
            'php_mbstring' => function_exists('mb_strlen'),
            'php_hmac_sha256' => function_exists('hash_hmac') && in_array('sha256', hash_hmac_algos(), true),
            'invoice_read_roles_valid' => $full !== null && $minimal !== null,
            'invoice_any_read_role_configured' => ($full ?? []) !== [] || ($minimal ?? []) !== [],
            'invoice_read_role_sets_disjoint' => $full !== null && $minimal !== null
                && array_intersect($full, $minimal) === [],
            'invoice_query_max_results_valid' => is_int($maxResults) && $maxResults >= 1 && $maxResults <= 100,
            'internal_api_key_id_valid' => $key !== null,
            'internal_api_secret_configured' => is_string($secret) && strlen($secret) >= 32
                && trim($secret) !== '' && preg_match('/^<.*>$/sD', trim($secret)) !== 1,
            'internal_api_clock_skew_valid' => is_int($skew) && $skew >= 30 && $skew <= 900,
            'invoice_query_signed_path_valid' => $this->signedPathValid($api['signed_path'] ?? null),
            'sif_database_connectivity' => $db !== null,
            'sif_database_mysql' => false,
            'sif_database_strict_errors' => false,
            'sif_database_autocommit' => false,
            'sif_schema_readable' => false,
        ];
        foreach (self::COLUMNS as $table => $_columns) {
            $checks[$table . '_columns'] = false;
        }
        $checks['internal_api_request_request_id_unique'] = false;
        $missing = [];

        if ($db !== null) {
            try {
                $checks['sif_database_mysql'] = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
                $checks['sif_database_strict_errors'] = $db->getAttribute(\PDO::ATTR_ERRMODE) === \PDO::ERRMODE_EXCEPTION;
                $checks['sif_database_autocommit'] = !$db->inTransaction()
                    && (int) $db->getAttribute(\PDO::ATTR_AUTOCOMMIT) === 1;
                if ($checks['sif_database_mysql'] && $checks['sif_database_strict_errors']
                    && $checks['sif_database_autocommit']) {
                    $missing = $this->inspectSchema($db, $checks);
                    $checks['sif_schema_readable'] = true;
                }
            } catch (\Throwable) {
                // SQL/configuration paths, credentials and raw exceptions are not diagnostics.
                $checks['sif_schema_readable'] = false;
            }
        }

        $failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
        return [
            'ok' => $failed === [],
            'ready' => $failed === [],
            'scope' => 'uc007-query-configuration-and-schema',
            'read_only' => true,
            'safe_to_deploy' => false,
            'environment' => $supportedEnvironment ? $environment : 'UNKNOWN',
            'configured_role_counts' => ['full' => count($full ?? []), 'minimal' => count($minimal ?? [])],
            'checks' => $checks,
            'failed' => $failed,
            'missing_columns' => $missing,
            'not_checked' => ['QUERY_DATA_AND_EXECUTION', 'INTRANET_SESSION_ACL_AND_PINS',
                'HTTP_HMAC_AND_REPLAY_EXECUTION', 'SIGNED_ROUTE_AND_KEY_ALIGNMENT_BETWEEN_HOSTS',
                'SQL_TYPES_DEFAULTS_AND_PERMISSIONS', 'BROWSER', 'UC080_CUSTODY_AND_ACCESS',
                'DOCUMENT_GENERATION', 'NOTIFICATIONS', 'HOSTING_AND_DEPLOYMENT'],
        ];
    }

    private function configuredText(mixed $value, int $maxCharacters): ?string
    {
        if (!is_string($value)) return null;
        $value = trim($value);
        if ($value === '' || preg_match('//u', $value) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
            || preg_match_all('/./us', $value) > $maxCharacters) {
            return null;
        }
        return $value;
    }

    private function signedPathValid(mixed $value): bool
    {
        $path = $this->configuredText($value, 255);
        if ($path === null || !str_starts_with($path, '/') || str_contains($path, '\\')
            || preg_match('/\s/u', $path) === 1) {
            return false;
        }
        // The mount point is configurable; require a path, not a URL, query or
        // fragment. Actual route/key agreement with INTRANET needs HTTP QA.
        return parse_url($path) === ['path' => $path];
    }

    /** @return list<string>|null */
    private function roles(mixed $roles): ?array
    {
        if (!is_array($roles) || !array_is_list($roles)) {
            return null;
        }
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role) || preg_match('//u', $role) !== 1
                || preg_match('/[\x00-\x1f\x7f,]/', $role) === 1) {
                return null;
            }
            $role = strtoupper(trim($role));
            if ($role === '') continue;
            if (strlen($role) > 80 || preg_match('/^<.*>$/D', $role) === 1) {
                return null;
            }
            $normalized[$role] = true;
        }
        return array_keys($normalized);
    }

    /** @return array<string,list<string>> */
    private function inspectSchema(\PDO $db, array &$checks): array
    {
        $tables = array_keys(self::COLUMNS);
        $statement = $db->prepare(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('
            . implode(',', array_fill(0, count($tables), '?')) . ')'
        );
        if ($statement === false || !$statement->execute($tables)) {
            throw new \RuntimeException('Schema inventory unavailable');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $present = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['TABLE_NAME'] ?? null)
                || !is_string($row['COLUMN_NAME'] ?? null)) {
                throw new \RuntimeException('Schema inventory unavailable');
            }
            $present[$row['TABLE_NAME']][$row['COLUMN_NAME']] = true;
        }
        $missing = [];
        foreach (self::COLUMNS as $table => $columns) {
            $absent = array_values(array_diff($columns, array_keys($present[$table] ?? [])));
            $checks[$table . '_columns'] = $absent === [];
            if ($absent !== []) $missing[$table] = $absent;
        }

        $index = $db->prepare(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 '
            . 'GROUP BY INDEX_NAME HAVING COUNT(*) = 1 '
            . 'AND MAX(CASE WHEN COLUMN_NAME = ? AND SUB_PART IS NULL THEN 1 ELSE 0 END) = 1 LIMIT 1'
        );
        if ($index === false || !$index->execute(['internal_api_request', 'REQUEST_ID'])) {
            throw new \RuntimeException('Schema inventory unavailable');
        }
        $checks['internal_api_request_request_id_unique'] = $index->fetchColumn() !== false;
        return $missing;
    }
}
