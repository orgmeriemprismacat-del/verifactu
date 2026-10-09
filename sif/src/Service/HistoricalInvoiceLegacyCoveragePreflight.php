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
        $recorded = false;
        if ($ledgerExists) {
            $stmt = $db->prepare(
                'SELECT COUNT(*) FROM sif_schema_migration WHERE MIGRATION_FILE = ?'
            );
            $stmt->execute([self::MIGRATION_FILE]);
            $recorded = (int) $stmt->fetchColumn() === 1;
        }
        $state = !$ledgerExists ? 'MISSING_MIGRATION_LEDGER'
            : ($tableExists
                ? ($recorded ? 'APPLIED' : 'PARTIAL_TABLE_WITHOUT_LEDGER')
                : ($recorded ? 'LEDGER_WITHOUT_TABLE' : 'NOT_APPLIED'));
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
            'nonhistorical_target' => $this->count($db,
                "SELECT COUNT(*) FROM fact_rels fr
                 LEFT JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA
                 WHERE fr.SOURCE_TYPE = {$source}
                 AND (f.UUID_FACTURA IS NULL OR f.ESTAT_FACTURA <> 'HISTORICAL'
                      OR f.SOURCE_CHANNEL <> 'MIGRACIO')"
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
        $stmt = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() === 1;
    }

    private function count(\PDO $db, string $sql): int
    {
        $stmt = $db->query($sql);
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('UC-011 coverage preflight SQL failed');
        }
        return (int) $stmt->fetchColumn();
    }
}
