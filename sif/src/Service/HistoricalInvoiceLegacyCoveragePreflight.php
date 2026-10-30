<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\MigrationReadOnlyPdo;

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
            $rows = MigrationReadOnlyPdo::rows($db,
                'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE = ?',
                [self::MIGRATION_FILE]
            );
            if (count($rows) > 1) {
                throw new \RuntimeException('UC-011 migration ledger lookup is ambiguous');
            }
            if ($rows !== []) {
                $row = $rows[0];
                if (array_keys($row) !== ['SHA256'] || !is_string($row['SHA256'])
                    || preg_match('/^[0-9a-f]{64}$/iD', $row['SHA256']) !== 1) {
                    throw new \RuntimeException('UC-011 migration ledger hash is not qualified');
                }
                $recordedHash = $row['SHA256'];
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
                 AND RELATION_TYPE <> 'HISTORIC_LINK'"
            ),
            // Historical origin strings participate in material idempotency.
            // Compare exact bytes even on case-insensitive MySQL collations:
            // old lowercase/case-variant rows need reconciliation before a
            // builder that canonicalizes them can safely replace retries.
            'noncanonical_historical_relation_tokens' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels fr
                 WHERE UPPER(TRIM(fr.SOURCE_TYPE)) = {$source}
                   AND (CAST(fr.SOURCE_TYPE AS BINARY) <> CAST({$source} AS BINARY)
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
            'nonhistorical_target' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels fr
                 LEFT JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
                 WHERE fr.SOURCE_TYPE = {$source}
                 AND (f.UUID_FACTURA IS NULL OR f.ESTAT_FACTURA <> 'HISTORICAL'
                      OR f.SOURCE_CHANNEL <> 'MIGRACIO')"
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
                    OR claims.SOURCE_TYPE <> {$source}
                    OR claims.SOURCE_ID <= 0
                    OR claims.IDEMPOTENCY_KEY <> f.IDEMPOTENCY_KEY
                    OR f.ESTAT_FACTURA <> 'HISTORICAL'
                    OR f.SOURCE_CHANNEL <> 'MIGRACIO'
                    OR NOT EXISTS (
                        SELECT 1 FROM fact_rels fr
                        WHERE fr.SOURCE_TYPE = claims.SOURCE_TYPE
                          AND fr.SOURCE_ID = claims.SOURCE_ID
                          AND fr.UUID_FACTURA = claims.UUID_FACTURA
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

    private function tableExists(\PDO $db, string $table): bool
    {
        $count = MigrationReadOnlyPdo::count($db,
            'SELECT COUNT(*) FROM information_schema.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        if ($count > 1) {
            throw new \RuntimeException('UC-011 table existence is ambiguous');
        }
        return $count === 1;
    }

    private function count(\PDO $db, string $sql): int
    {
        return MigrationReadOnlyPdo::count($db, $sql);
    }
}
