-- UC-011 SELECT ONLY: verify provenance of material historical line sources.
-- This counts conflicts without names, NIFs, invoice amounts or personal rows.
-- A line's HISTORIC_WEB_FACTURES/SOURCE_ID must match the invoice origin in SIF.
-- Do not infer INSCRIPCIO or bank payments from line source types.
SELECT
  COUNT(*) AS historical_lines_claiming_legacy_source,
  SUM(
    CASE WHEN l.SOURCE_ID IS NULL OR l.SOURCE_ID <= 0
      OR NOT EXISTS (
        SELECT 1 FROM fact_rels fr
        WHERE fr.UUID_FACTURA = l.UUID_FACTURA
          AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
          AND fr.RELATION_TYPE = 'HISTORIC_LINK'
          AND fr.SOURCE_ID = l.SOURCE_ID
      ) THEN 1 ELSE 0 END
  ) AS lines_with_unreconciled_historical_source
FROM factura_linia l
INNER JOIN factura f ON f.UUID_FACTURA = l.UUID_FACTURA
WHERE f.ESTAT_FACTURA = 'HISTORICAL'
  AND f.SOURCE_CHANNEL = 'MIGRACIO'
  AND UPPER(TRIM(l.SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES';
