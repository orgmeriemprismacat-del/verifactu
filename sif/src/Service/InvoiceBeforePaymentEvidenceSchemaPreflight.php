<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Read-only UC-069 evidence schema preflight, not a migration runner. */
final class InvoiceBeforePaymentEvidenceSchemaPreflight
{
    private const PROFILE_COLUMNS = [
        'UUID_PROFILE_VERSION', 'SUBJECT_TYPE', 'SUBJECT_ID', 'VERSION_NO',
        'BILLING_SNAPSHOT_JSON', 'SNAPSHOT_HASH', 'VALID_FROM',
        'CHANGE_REASON', 'ACTOR_ID', 'CORRELATION_ID',
    ];
    private const AUDIT_COLUMNS = [
        'UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID', 'CAUSATION_ID',
        'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID',
        'SOURCE_ENVIRONMENT', 'SOURCE_CHANNEL', 'ACTOR_TYPE', 'ACTOR_ID',
        'ACTOR_ROLE', 'REASON_CODE', 'BEFORE_HASH', 'AFTER_HASH',
        'CHANGESET_JSON', 'ERROR_CODE', 'OCCURRED_AT',
    ];

    /** @return array<string, bool> */
    public static function inspect(\PDO $db): array
    {
        $profile = self::tableExists($db, 'billing_profile_history');
        $audit = self::tableExists($db, 'sif_audit_event');
        $profileColumns = $profile && self::hasColumns($db, 'billing_profile_history', self::PROFILE_COLUMNS);
        $auditColumns = $audit && self::hasColumns($db, 'sif_audit_event', self::AUDIT_COLUMNS);

        return [
            'sif_billing_profile_history_table' => $profile,
            'sif_billing_profile_history_columns' => $profileColumns,
            'sif_billing_profile_unique_version' => $profileColumns && self::hasUniqueVersionIndex($db),
            'sif_billing_profile_storage' => $profileColumns && self::hasSafeStorage($db, 'billing_profile_history'),
            'sif_audit_event_table' => $audit,
            'sif_audit_event_columns' => $auditColumns,
            'sif_audit_event_storage' => $auditColumns && self::hasSafeStorage($db, 'sif_audit_event'),
        ];
    }

    private static function tableExists(\PDO $db, string $table): bool
    {
        // Table names are fixed constants, never supplied by HTTP/CLI users.
        $quoted = $db->quote($table);
        if (!is_string($quoted)) {
            return false;
        }
        $stmt = $db->query('SHOW TABLES LIKE ' . $quoted);

        // '_' in a LIKE expression is a wildcard. Only an exact table
        // name satisfies preflight, even if SHOW returns several matches.
        if ($stmt === false) {
            return false;
        }
        foreach ($stmt->fetchAll(\PDO::FETCH_NUM) as $row) {
            if (($row[0] ?? null) === $table) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $required */
    private static function hasColumns(\PDO $db, string $table, array $required): bool
    {
        $stmt = $db->query('SHOW COLUMNS FROM `' . $table . '`');
        if ($stmt === false) {
            return false;
        }
        $found = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (is_string($row['Field'] ?? null)) {
                $found[$row['Field']] = true;
            }
        }
        foreach ($required as $column) {
            if (!isset($found[$column])) {
                return false;
            }
        }
        return true;
    }

    /** The fiscal evidence must roll back atomically and store UTF-8 text. */
    private static function hasSafeStorage(\PDO $db, string $table): bool
    {
        $quoted = $db->quote($table);
        if (!is_string($quoted)) {
            return false;
        }
        $stmt = $db->query('SHOW TABLE STATUS LIKE ' . $quoted);
        if ($stmt === false) {
            return false;
        }
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (($row['Name'] ?? null) === $table) {
                return strtoupper((string) ($row['Engine'] ?? '')) === 'INNODB'
                    && str_starts_with(strtolower((string) ($row['Collation'] ?? '')), 'utf8mb4_');
            }
        }
        return false;
    }

    private static function hasUniqueVersionIndex(\PDO $db): bool
    {
        $stmt = $db->query('SHOW INDEX FROM `billing_profile_history`');
        if ($stmt === false) {
            return false;
        }
        $indexes = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if ((int) ($row['Non_unique'] ?? 1) !== 0
                || !is_string($row['Key_name'] ?? null)
                || !is_string($row['Column_name'] ?? null)) {
                continue;
            }
            $position = (int) ($row['Seq_in_index'] ?? 0);
            if ($position > 0) {
                $indexes[$row['Key_name']][$position] = $row['Column_name'];
            }
        }
        foreach ($indexes as $columns) {
            ksort($columns, SORT_NUMERIC);
            if (array_values($columns) === ['SUBJECT_TYPE', 'SUBJECT_ID', 'VERSION_NO']) {
                return true;
            }
        }
        return false;
    }
}
