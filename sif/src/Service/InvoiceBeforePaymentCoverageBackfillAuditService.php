<?php

namespace Prisma\Sif\Service;

final class InvoiceBeforePaymentCoverageBackfillAuditService
{
    public function audit(\PDO $db): array
    {
        $duplicateRows = $this->rows(
            $db,
            "SELECT fr.UUID_FACTURA,
                    fr.SOURCE_ID,
                    COUNT(*) AS RELATION_COUNT
             FROM fact_rels fr
             INNER JOIN factura f
               ON f.UUID_FACTURA = fr.UUID_FACTURA
             WHERE f.EMESA_ABANS_COBRAMENT = 1
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.RELATION_TYPE = 'ORIGIN'
               AND fr.SOURCE_ID IS NOT NULL
             GROUP BY fr.UUID_FACTURA, fr.SOURCE_ID
             HAVING COUNT(*) > 1
             ORDER BY fr.UUID_FACTURA, fr.SOURCE_ID"
        );

        $conflictingOrigins = $this->rows(
            $db,
            "SELECT fr.SOURCE_ID,
                    COUNT(DISTINCT fr.UUID_FACTURA) AS INVOICE_COUNT
             FROM fact_rels fr
             INNER JOIN factura f
               ON f.UUID_FACTURA = fr.UUID_FACTURA
             WHERE f.EMESA_ABANS_COBRAMENT = 1
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.RELATION_TYPE = 'ORIGIN'
               AND fr.SOURCE_ID IS NOT NULL
             GROUP BY fr.SOURCE_ID
             HAVING COUNT(DISTINCT fr.UUID_FACTURA) > 1
             ORDER BY fr.SOURCE_ID"
        );

        $missingIdempotency = $this->rows(
            $db,
            "SELECT DISTINCT f.UUID_FACTURA, f.NUM_VISIBLE
             FROM factura f
             INNER JOIN fact_rels fr
               ON fr.UUID_FACTURA = f.UUID_FACTURA
             WHERE f.EMESA_ABANS_COBRAMENT = 1
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.RELATION_TYPE = 'ORIGIN'
               AND fr.SOURCE_ID IS NOT NULL
               AND (f.IDEMPOTENCY_KEY IS NULL OR TRIM(f.IDEMPOTENCY_KEY) = '')
             ORDER BY f.UUID_FACTURA"
        );

        $invalidOrigins = $this->rows(
            $db,
            "SELECT fr.UUID_FACTURA, fr.SOURCE_ID
             FROM fact_rels fr
             INNER JOIN factura f
               ON f.UUID_FACTURA = fr.UUID_FACTURA
             WHERE f.EMESA_ABANS_COBRAMENT = 1
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.RELATION_TYPE = 'ORIGIN'
               AND (fr.SOURCE_ID IS NULL OR fr.SOURCE_ID <= 0)
             ORDER BY fr.UUID_FACTURA"
        );

        $safe = $duplicateRows === []
            && $conflictingOrigins === []
            && $missingIdempotency === []
            && $invalidOrigins === [];

        return [
            'ok' => true,
            'scope' => 'UC004_COVERAGE_BACKFILL_PRECHECK',
            'safe_for_backfill' => $safe,
            'duplicate_relation_row_count' => count($duplicateRows),
            'conflicting_origin_count' => count($conflictingOrigins),
            'missing_idempotency_count' => count($missingIdempotency),
            'invalid_origin_count' => count($invalidOrigins),
            'duplicate_relation_rows' => array_slice($duplicateRows, 0, 20),
            'conflicting_origins' => array_slice($conflictingOrigins, 0, 20),
            'missing_idempotency' => array_slice($missingIdempotency, 0, 20),
            'invalid_origins' => array_slice($invalidOrigins, 0, 20),
        ];
    }

    private function rows(\PDO $db, string $sql): array
    {
        $stmt = $db->query($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Could not execute UC-004 coverage backfill audit query');
        }

        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }
}
