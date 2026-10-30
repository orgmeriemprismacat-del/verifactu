<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Read-only aggregate preflight. Does not approve a productive migration. */
final class HistoricalInvoiceLegacyCoveragePreflight
{
    private const MIGRATION_FILE = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';

    public function inspect(\PDO $db): array
    {
        $tableExists = $this->tableExists($db, 'historical_invoice_legacy_coverage');
        $ledgerExists = $this->tableExists($db, 'sif_schema_migration');
        $recordedHash = null;
        if ($ledgerExists) {
            $stmt = $db->prepare(
                'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE = ?'
            );
            if (!$stmt instanceof \PDOStatement || $stmt->execute([self::MIGRATION_FILE]) !== true) {
                throw new \RuntimeException('UC-011 historical migration ledger lookup failed');
            }
            $value = $stmt->fetchColumn();
            $this->assertSqlReadSuccess($stmt);
            if (is_string($value)) {
                $recordedHash = $value;
            }
        }

        $migrationPath = dirname(__DIR__, 2)
            . '/database/migrations/' . self::MIGRATION_FILE;
        $expectedHash = is_file($migrationPath) ? hash_file('sha256', $migrationPath) : false;
        $recorded = $recordedHash !== null;
        $state = $expectedHash === false ? 'MISSING_MIGRATION_FILE'
            : ($recorded && !hash_equals($expectedHash, $recordedHash)
                ? 'LEDGER_HASH_MISMATCH'
                : ($tableExists && !$recorded
                    ? 'PARTIAL_TABLE_WITHOUT_LEDGER'
                    : (!$ledgerExists ? 'MISSING_MIGRATION_LEDGER'
                        : ($tableExists ? 'APPLIED'
                            : ($recorded ? 'LEDGER_WITHOUT_TABLE' : 'NOT_APPLIED')))));
        $source = "'HISTORIC_WEB_FACTURES'";
        $counts = [
            'invalid_source_id' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE = {$source}
                 AND (SOURCE_ID IS NULL OR SOURCE_ID <= 0)"
            ),
            'invalid_relation_type' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE = {$source}
                 AND COALESCE(RELATION_TYPE, '') <> 'HISTORIC_LINK'"
            ),
            // Historical origin strings participate in material idempotency.
            // Compare exact bytes even on case-insensitive MySQL collations:
            // old lowercase/case-variant rows need reconciliation before a
            // builder that canonicalizes them can safely replace retries.
            'noncanonical_historical_relation_tokens' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels fr
                 WHERE UPPER(TRIM(fr.SOURCE_TYPE)) = {$source}
                   AND (CAST(fr.SOURCE_TYPE AS BINARY) <> CAST({$source} AS BINARY)
                     OR fr.RELATION_TYPE IS NULL
                     OR CAST(fr.RELATION_TYPE AS BINARY) <> CAST('HISTORIC_LINK' AS BINARY))"
            ),
            'noncanonical_historical_line_tokens' => $this->count($db,
                "SELECT COUNT(*) FROM factura_linia l
                 INNER JOIN factura f ON f.UUID_FACTURA = l.UUID_FACTURA
                 WHERE f.ESTAT_FACTURA = 'HISTORICAL'
                   AND f.SOURCE_CHANNEL = 'MIGRACIO'
                   AND UPPER(TRIM(l.SOURCE_TYPE)) = {$source}
                   AND CAST(l.SOURCE_TYPE AS BINARY) <> CAST({$source} AS BINARY)"
            ),
            // Query an existence bit rather than counting every bad line
            // on each import. The full diagnostic SELECT reports actual
            // mismatch counts separately. A bad historical material origin
            // makes the claims lineage unsafe even if claim rows look valid.
            'historical_line_source_mismatch_present' => $this->count($db,
                "SELECT EXISTS (
                   SELECT 1 FROM factura_linia l
                   INNER JOIN factura f ON f.UUID_FACTURA = l.UUID_FACTURA
                   WHERE f.ESTAT_FACTURA = 'HISTORICAL'
                     AND f.SOURCE_CHANNEL = 'MIGRACIO'
                     AND UPPER(TRIM(l.SOURCE_TYPE)) = {$source}
                     AND (
                       l.SOURCE_ID IS NULL OR l.SOURCE_ID <= 0
                       OR NOT EXISTS (
                         SELECT 1 FROM fact_rels fr
                         WHERE fr.UUID_FACTURA = l.UUID_FACTURA
                           AND fr.SOURCE_TYPE = {$source}
                           AND fr.RELATION_TYPE = 'HISTORIC_LINK'
                           AND fr.SOURCE_ID = l.SOURCE_ID
                       )
                     )
                )"
            ),
            // Existing R with several originals is valid; an orphan original,
            // conflicting fiscal state/mode or missing original provenance is
            // not. Check existence only, never collapse or rewrite the links.
            'historical_r_without_lineage_present' => $this->count($db,
                "SELECT EXISTS (
                    SELECT 1 FROM factura r
                    WHERE r.ESTAT_FACTURA = 'HISTORICAL'
                      AND r.SOURCE_CHANNEL = 'MIGRACIO'
                      AND r.TIPUS_SERIE = 'R'
                      AND NOT EXISTS (
                        SELECT 1 FROM factura_rectificacio rr
                        WHERE rr.UUID_FACTURA_RECTIFICATIVA = r.UUID_FACTURA
                      )
                )"
            ),
            'historical_r_lineage_inconsistent_present' => $this->count($db,
                "SELECT EXISTS (
                   SELECT 1 FROM factura_rectificacio rr
                   INNER JOIN factura r ON r.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICATIVA
                   LEFT JOIN factura original ON original.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICADA
                   WHERE r.ESTAT_FACTURA = 'HISTORICAL'
                     AND r.SOURCE_CHANNEL = 'MIGRACIO'
                     AND (CAST(rr.UUID_FACTURA_RECTIFICATIVA AS BINARY) <> CAST(r.UUID_FACTURA AS BINARY)
                       OR CAST(COALESCE(r.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
                       OR CAST(COALESCE(r.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
                       OR CAST(rr.UUID_FACTURA_RECTIFICADA AS BINARY) <> CAST(original.UUID_FACTURA AS BINARY)
                       OR CAST(COALESCE(r.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
                       OR CAST(COALESCE(r.TIPUS_SERIE, '') AS BINARY) <> CAST('R' AS BINARY)
                       OR CAST(COALESCE(r.TIPUS_FACTURA, '') AS BINARY) NOT IN (CAST('R1' AS BINARY), CAST('R2' AS BINARY), CAST('R3' AS BINARY), CAST('R4' AS BINARY), CAST('R5' AS BINARY))
                       OR original.UUID_FACTURA IS NULL
                       OR CAST(COALESCE(original.ESTAT_FACTURA,'') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
                       OR CAST(COALESCE(original.ESTAT_AEAT,'') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
                       OR CAST(COALESCE(original.SOURCE_CHANNEL,'') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
                       OR CAST(COALESCE(original.TIPUS_SERIE,'') AS BINARY) NOT IN (CAST('A' AS BINARY), CAST('D' AS BINARY))
                       OR CAST(COALESCE(rr.MODE_RECTIFICACIO, '') AS BINARY) NOT IN (CAST('DIFERENCIES' AS BINARY), CAST('SUBSTITUCIO' AS BINARY))
                       OR TRIM(COALESCE(rr.MOTIU, '')) = ''
                       OR NOT EXISTS (
                         SELECT 1 FROM fact_rels fr
                         WHERE fr.UUID_FACTURA = original.UUID_FACTURA
                           AND CAST(fr.UUID_FACTURA AS BINARY) = CAST(original.UUID_FACTURA AS BINARY)
                           AND fr.SOURCE_TYPE = {$source}
                           AND fr.RELATION_TYPE = 'HISTORIC_LINK'
                           AND fr.SOURCE_ID > 0
                       )
                     )
                )"
            ),
            'nonhistorical_target' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels fr
                 LEFT JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
                 WHERE fr.SOURCE_TYPE = {$source}
                 AND (f.UUID_FACTURA IS NULL
                      OR CAST(fr.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)
                      OR CAST(COALESCE(f.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
                      OR CAST(COALESCE(f.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
                      OR CAST(COALESCE(f.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY))"
            ),
            'historic_invoice_missing_legacy_origin' => $this->count($db,
                "SELECT COUNT(*) FROM factura f
                 WHERE f.ESTAT_FACTURA = 'HISTORICAL'
                   AND f.SOURCE_CHANNEL = 'MIGRACIO'
                   AND NOT EXISTS (
                       SELECT 1 FROM fact_rels fr
                       WHERE fr.UUID_FACTURA = f.UUID_FACTURA
                         AND fr.SOURCE_TYPE = {$source}
                         AND fr.SOURCE_ID > 0
                         AND fr.RELATION_TYPE = 'HISTORIC_LINK'
                   )"
            ),
            'duplicate_relation_rows' => $this->count($db,
                "SELECT COUNT(*) FROM (
                    SELECT SOURCE_ID, UUID_FACTURA FROM fact_rels
                    WHERE SOURCE_TYPE = {$source}
                    GROUP BY SOURCE_ID, UUID_FACTURA HAVING COUNT(*) > 1
                ) grouped"
            ),
            'origin_multiple_invoices' => $this->count($db,
                "SELECT COUNT(*) FROM (
                    SELECT SOURCE_ID FROM fact_rels WHERE SOURCE_TYPE = {$source}
                    GROUP BY SOURCE_ID HAVING COUNT(DISTINCT UUID_FACTURA) > 1
                ) grouped"
            ),
            'invoice_multiple_origins' => $this->count($db,
                "SELECT COUNT(*) FROM (
                    SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE = {$source}
                    GROUP BY UUID_FACTURA HAVING COUNT(DISTINCT SOURCE_ID) > 1
                ) grouped"
            ),
            'idempotency_multiple_origins' => $this->count($db,
                "SELECT COUNT(*) FROM (
                    SELECT f.IDEMPOTENCY_KEY FROM fact_rels fr
                    INNER JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
                    WHERE fr.SOURCE_TYPE = {$source}
                    GROUP BY f.IDEMPOTENCY_KEY
                    HAVING COUNT(DISTINCT fr.SOURCE_ID) > 1
                ) grouped"
            ),
        ];
        if ($tableExists) {
            // The DDL ledger alone does not prove the backfilled claims are complete.
            $counts['unclaimed_legacy_sources'] = $this->count($db,
                "SELECT COUNT(*) FROM (
                    SELECT SOURCE_ID FROM fact_rels
                    WHERE SOURCE_TYPE = {$source} AND SOURCE_ID > 0
                    GROUP BY SOURCE_ID
                ) origins
                WHERE NOT EXISTS (
                    SELECT 1 FROM historical_invoice_legacy_coverage claims
                    WHERE claims.SOURCE_TYPE = {$source}
                      AND claims.SOURCE_ID = origins.SOURCE_ID
                )"
            );
            $counts['claim_relation_or_payload_mismatch'] = $this->count($db,
                "SELECT COUNT(*) FROM historical_invoice_legacy_coverage claims
                 LEFT JOIN factura f ON f.UUID_FACTURA = claims.UUID_FACTURA
                 WHERE f.UUID_FACTURA IS NULL
                    OR CAST(claims.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)
                    OR claims.SOURCE_TYPE IS NULL
                    OR CAST(claims.SOURCE_TYPE AS BINARY) <> CAST({$source} AS BINARY)
                    OR claims.SOURCE_ID <= 0
                    OR claims.IDEMPOTENCY_KEY IS NULL
                    OR f.IDEMPOTENCY_KEY IS NULL
                    OR CAST(claims.IDEMPOTENCY_KEY AS BINARY) <> CAST(f.IDEMPOTENCY_KEY AS BINARY)
                    OR CAST(COALESCE(f.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
                    OR CAST(COALESCE(f.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
                    OR CAST(COALESCE(f.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
                    OR NOT EXISTS (
                        SELECT 1 FROM fact_rels fr
                        WHERE fr.SOURCE_TYPE = claims.SOURCE_TYPE
                          AND fr.SOURCE_ID = claims.SOURCE_ID
                          AND fr.UUID_FACTURA = claims.UUID_FACTURA
                          AND CAST(fr.UUID_FACTURA AS BINARY) = CAST(claims.UUID_FACTURA AS BINARY)
                          AND fr.RELATION_TYPE = 'HISTORIC_LINK'
                    )"
            );
        }
        $blocking = array_sum($counts);
        return [
            'ok' => true,
            'read_only' => true,
            'schema_state' => $state,
            'migration_file' => self::MIGRATION_FILE,
            'legacy_source_relations' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels WHERE SOURCE_TYPE = {$source}"
            ),
            'blocking_group_counts' => $counts,
            'blocking_count' => $blocking,
            'ready_for_schema_migration' => $state === 'NOT_APPLIED' && $blocking === 0,
            'already_applied' => $state === 'APPLIED',
            'production_authorized' => false,
        ];
    }

    /**
     * A CREATE-only structural package is not an import-ready UC-011 claim
     * backfill. Both ledger/material state and all source/UUID counts must
     * be reconciled by the canonical preflight.
     *
     * Pure to allow fail-closed regression tests without a database.
     */
    public static function readyForControlledImport(array $inspection): bool
    {
        return ($inspection['ok'] ?? null) === true
            && ($inspection['read_only'] ?? null) === true
            && ($inspection['schema_state'] ?? null) === 'APPLIED'
            && ($inspection['already_applied'] ?? null) === true
            && is_int($inspection['blocking_count'] ?? null)
            && $inspection['blocking_count'] === 0
            && is_array($inspection['blocking_group_counts'] ?? null)
            && $inspection['blocking_group_counts'] !== []
            // An incomplete set of zero-valued checks is not approval.
            && self::hasAllBlockingGroups($inspection['blocking_group_counts'])
            && array_reduce(
                $inspection['blocking_group_counts'],
                static fn (bool $ok, mixed $value): bool =>
                    $ok && is_int($value) && $value === 0,
                true
            );
    }

    /** A truncated preflight result can never authorize an import. */
    private static function hasAllBlockingGroups(array $counts): bool
    {
        foreach ([
            'invalid_source_id',
            'invalid_relation_type',
            'noncanonical_historical_relation_tokens',
            'noncanonical_historical_line_tokens',
            'historical_line_source_mismatch_present',
            'historical_r_without_lineage_present',
            'historical_r_lineage_inconsistent_present',
            'nonhistorical_target',
            'historic_invoice_missing_legacy_origin',
            'duplicate_relation_rows',
            'origin_multiple_invoices',
            'invoice_multiple_origins',
            'idempotency_multiple_origins',
            'unclaimed_legacy_sources',
            'claim_relation_or_payload_mismatch',
        ] as $name) {
            if (!array_key_exists($name, $counts)) return false;
        }
        return true;
    }

    private function tableExists(\PDO $db, string $table): bool
    {
        $stmt = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        if (!$stmt instanceof \PDOStatement || $stmt->execute([$table]) !== true) {
            throw new \RuntimeException('UC-011 information_schema lookup failed');
        }
        $value = $stmt->fetchColumn();
        $this->assertSqlReadSuccess($stmt);
        return $this->strictCount($value) === 1;
    }

    private function count(\PDO $db, string $sql): int
    {
        $stmt = $db->query($sql);
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('UC-011 coverage preflight SQL failed');
        }
        $value = $stmt->fetchColumn();
        $this->assertSqlReadSuccess($stmt);
        // COUNT(*) always returns a nonnegative integer. Never interpret
        // false, an exponent, a fraction or overflow as "zero blockers".
        return $this->strictCount($value);
    }

    /** Even a numeric-looking result is untrusted if PDO ended in error. */
    private function assertSqlReadSuccess(\PDOStatement $statement): void
    {
        try {
            $state = $statement->errorCode();
        } catch (\Throwable) {
            throw new \RuntimeException('UC011_COVERAGE_SQLSTATE_UNAVAILABLE');
        }
        if ($state !== '00000') {
            throw new \RuntimeException('UC011_COVERAGE_SQL_READ_FAILED');
        }
    }

    private function strictCount(mixed $value): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            $digits = ltrim($value, '0');
            $digits = $digits === '' ? '0' : $digits;
            $limit = (string) PHP_INT_MAX;
            if (strlen($digits) < strlen($limit)
                || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) <= 0)) {
                return (int) $digits;
            }
        }
        throw new \RuntimeException('UC-011 preflight COUNT(*) returned an untrusted value');
    }
}
