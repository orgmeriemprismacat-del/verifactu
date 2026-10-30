-- UC-011 / read-only / aggregate only / NO permission to import or mutate.
-- Run against an isolated MySQL8 restored snapshot or an authorized read-only
-- production diagnostic. Does not return invoice UUIDs, names, IDs, NIF or amounts.
-- Parent joins can be NOCASE/collation-equal but not byte-identical.
-- The canonical preflight's historical_r_lineage_inconsistent_present blocks
-- any nonzero discrepancy before a schema recovery or fiscal import.

SELECT
  COUNT(*) AS historical_rectification_links_checked,
  COALESCE(SUM(CASE
    WHEN CAST(rr.UUID_FACTURA_RECTIFICATIVA AS BINARY)
       <> CAST(r.UUID_FACTURA AS BINARY)
    THEN 1 ELSE 0 END), 0) AS rectifier_uuid_literal_discrepancies,
  COALESCE(SUM(CASE
    WHEN original.UUID_FACTURA IS NULL
      OR CAST(rr.UUID_FACTURA_RECTIFICADA AS BINARY)
       <> CAST(original.UUID_FACTURA AS BINARY)
    THEN 1 ELSE 0 END), 0) AS original_uuid_literal_or_missing_discrepancies,
  COALESCE(SUM(CASE
    WHEN original.UUID_FACTURA IS NOT NULL AND NOT EXISTS (
      SELECT 1 FROM fact_rels fr
      WHERE fr.UUID_FACTURA = original.UUID_FACTURA
        AND CAST(fr.UUID_FACTURA AS BINARY)
          = CAST(original.UUID_FACTURA AS BINARY)
        AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
        AND fr.RELATION_TYPE = 'HISTORIC_LINK'
        AND fr.SOURCE_ID > 0
    )
    THEN 1 ELSE 0 END), 0) AS original_provenance_missing_or_not_literal
FROM factura_rectificacio rr
INNER JOIN factura r
  ON r.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICATIVA
LEFT JOIN factura original
  ON original.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICADA
WHERE r.ESTAT_FACTURA = 'HISTORICAL'
  AND r.SOURCE_CHANNEL = 'MIGRACIO';
