<?php

namespace Prisma\Sif\Service;

final class InvoiceBeforePaymentCoverageAuditService
{
    public function audit(\PDO $db): array
    {
        return [
            'missing_claims' => $this->scalarCount(
                $db,
                "SELECT COUNT(*)
                 FROM fact_rels fr
                 INNER JOIN factura f
                   ON f.UUID_FACTURA = fr.UUID_FACTURA
                 LEFT JOIN invoice_before_payment_coverage c
                   ON c.SOURCE_TYPE = 'INSCRIPCIO'
                  AND c.SOURCE_ID = fr.SOURCE_ID
                  AND c.UUID_FACTURA = fr.UUID_FACTURA
                 WHERE f.EMESA_ABANS_COBRAMENT = 1
                   AND fr.SOURCE_TYPE = 'INSCRIPCIO'
                   AND fr.RELATION_TYPE = 'ORIGIN'
                   AND fr.SOURCE_ID IS NOT NULL
                   AND c.ID IS NULL"
            ),
            'orphaned_claims' => $this->scalarCount(
                $db,
                "SELECT COUNT(*)
                 FROM invoice_before_payment_coverage c
                 LEFT JOIN factura f
                   ON f.UUID_FACTURA = c.UUID_FACTURA
                 LEFT JOIN fact_rels fr
                   ON fr.UUID_FACTURA = c.UUID_FACTURA
                  AND fr.SOURCE_TYPE = 'INSCRIPCIO'
                  AND fr.SOURCE_ID = c.SOURCE_ID
                  AND fr.RELATION_TYPE = 'ORIGIN'
                 WHERE c.SOURCE_TYPE <> 'INSCRIPCIO'
                    OR f.UUID_FACTURA IS NULL
                    OR COALESCE(f.EMESA_ABANS_COBRAMENT, 0) <> 1
                    OR fr.ID IS NULL"
            ),
            'idempotency_mismatches' => $this->scalarCount(
                $db,
                "SELECT COUNT(*)
                 FROM invoice_before_payment_coverage c
                 INNER JOIN factura f
                   ON f.UUID_FACTURA = c.UUID_FACTURA
                 WHERE NOT (c.IDEMPOTENCY_KEY <=> f.IDEMPOTENCY_KEY)"
            ),
        ];
    }

    public function isConsistent(array $audit): bool
    {
        return (int) ($audit['missing_claims'] ?? -1) === 0
            && (int) ($audit['orphaned_claims'] ?? -1) === 0
            && (int) ($audit['idempotency_mismatches'] ?? -1) === 0;
    }

    private function scalarCount(\PDO $db, string $sql): int
    {
        $stmt = $db->query($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Could not execute UC-004 coverage audit query');
        }

        return (int) $stmt->fetchColumn();
    }
}
