-- UC-011 / 30-10-2026. Strictly SELECT-only cross-schema audit.
-- Derived from the frozen 28-10-2026 gestio and sif_dev dumps.
-- Run only with SELECT authorization and access to BOTH schemas; adapt names
-- to the actual authorized snapshot. No INSERT/ALTER/UPDATE/DELETE, no import.
-- Returns aggregate counts, NEVER tax/customer row-level identifiers.
-- A green aggregate is NOT a bank receipt, original PDF or fiscal approval.

SELECT 'gestio_legacy_factures' AS control, COUNT(*) AS value FROM gestio.factures;
SELECT 'sif_factura' AS control, COUNT(*) AS value FROM sif_dev.factura;
SELECT 'legacy_with_exact_sif_origin' AS control, COUNT(*) AS value
  FROM gestio.factures g
 WHERE EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
                WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                  AND fr.RELATION_TYPE='HISTORIC_LINK' AND fr.SOURCE_ID=g.id);
SELECT 'legacy_without_exact_sif_origin' AS control, COUNT(*) AS value
  FROM gestio.factures g
 WHERE NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
                     WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                       AND fr.RELATION_TYPE='HISTORIC_LINK' AND fr.SOURCE_ID=g.id);
SELECT 'legacy_unlinked_R' AS control, COUNT(*) AS value
  FROM gestio.factures g WHERE g.tipus='R'
    AND NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
     WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id);
SELECT 'legacy_unlinked_A_entity_SL' AS control, COUNT(*) AS value
  FROM gestio.factures g WHERE g.tipus='A' AND UPPER(TRIM(g.entitat))='SL'
    AND NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
     WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id);
SELECT 'legacy_unlinked_A_other' AS control, COUNT(*) AS value
  FROM gestio.factures g WHERE g.tipus='A' AND NOT (UPPER(TRIM(g.entitat)) <=> 'SL')
    AND NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
     WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id);
SELECT 'linked_number_aliases_review_only' AS control, COUNT(*) AS value
  FROM gestio.factures g JOIN sif_dev.fact_rels fr
    ON fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id
  JOIN sif_dev.factura f ON f.UUID_FACTURA=fr.UUID_FACTURA
 WHERE CAST(g.num AS BINARY) <> CAST(f.NUM_VISIBLE AS BINARY);
SELECT 'unlinked_number_only_matches_review' AS control, COUNT(*) AS value
  FROM gestio.factures g
 WHERE NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
  WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id)
   AND EXISTS (SELECT 1 FROM sif_dev.factura f
      WHERE CAST(f.NUM_VISIBLE AS BINARY)=CAST(g.num AS BINARY));
SELECT 'existing_payment_date_differences_review_only' AS control, COUNT(*) AS value
  FROM gestio.factures g JOIN sif_dev.fact_rels fr
    ON fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id
  JOIN sif_dev.factura f ON f.UUID_FACTURA=fr.UUID_FACTURA
 WHERE NOT (g.data_pagament <=> f.DATA_PAGAMENT);

-- The same three material blocker families in the strict #870 preflight:
SELECT 'historical_line_source_mismatch_present' AS control, EXISTS (
 SELECT 1 FROM sif_dev.factura_linia l
 INNER JOIN sif_dev.factura f ON f.UUID_FACTURA=l.UUID_FACTURA
 WHERE f.ESTAT_FACTURA='HISTORICAL' AND f.SOURCE_CHANNEL='MIGRACIO'
   AND UPPER(TRIM(l.SOURCE_TYPE))='HISTORIC_WEB_FACTURES'
   AND (l.SOURCE_ID IS NULL OR l.SOURCE_ID<=0 OR NOT EXISTS (
     SELECT 1 FROM sif_dev.fact_rels fr
     WHERE fr.UUID_FACTURA=l.UUID_FACTURA AND fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
       AND fr.RELATION_TYPE='HISTORIC_LINK' AND fr.SOURCE_ID=l.SOURCE_ID))) AS value;
SELECT 'historical_r_without_lineage_present' AS control, EXISTS (
 SELECT 1 FROM sif_dev.factura r
 WHERE r.ESTAT_FACTURA='HISTORICAL' AND r.SOURCE_CHANNEL='MIGRACIO'
   AND r.TIPUS_SERIE='R' AND NOT EXISTS (
     SELECT 1 FROM sif_dev.factura_rectificacio rr
     WHERE rr.UUID_FACTURA_RECTIFICATIVA=r.UUID_FACTURA)) AS value;
SELECT 'historical_r_lineage_inconsistent_present' AS control, EXISTS (
 SELECT 1 FROM sif_dev.factura_rectificacio rr
 INNER JOIN sif_dev.factura r ON r.UUID_FACTURA=rr.UUID_FACTURA_RECTIFICATIVA
 LEFT JOIN sif_dev.factura o ON o.UUID_FACTURA=rr.UUID_FACTURA_RECTIFICADA
 WHERE r.ESTAT_FACTURA='HISTORICAL' AND r.SOURCE_CHANNEL='MIGRACIO'
   AND (COALESCE(r.ESTAT_AEAT,'')<>'NO_VERIFACTU'
    OR COALESCE(r.TIPUS_SERIE,'')<>'R'
    OR COALESCE(r.TIPUS_FACTURA,'') NOT IN ('R1','R2','R3','R4','R5')
    OR o.UUID_FACTURA IS NULL
    OR COALESCE(o.ESTAT_FACTURA,'')<>'HISTORICAL'
    OR COALESCE(o.ESTAT_AEAT,'')<>'NO_VERIFACTU'
    OR COALESCE(o.SOURCE_CHANNEL,'')<>'MIGRACIO'
    OR COALESCE(o.TIPUS_SERIE,'') NOT IN ('A','D')
    OR COALESCE(rr.MODE_RECTIFICACIO,'') NOT IN ('DIFERENCIES','SUBSTITUCIO')
    OR TRIM(COALESCE(rr.MOTIU,''))=''
    OR NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr
      WHERE fr.UUID_FACTURA=o.UUID_FACTURA
        AND fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
        AND fr.RELATION_TYPE='HISTORIC_LINK'
        AND fr.SOURCE_ID>0))) AS value;

-- Financial evidence is SIF-internal only, NOT bank confirmation:
SELECT 'payment_global_allocation_discrepancies' AS control, COUNT(*) AS value
  FROM sif_dev.payment_transaction p LEFT JOIN (
    SELECT UUID_PAYMENT,SUM(IMPORT_ASSIGNAT) AS assigned
      FROM sif_dev.payment_allocation GROUP BY UUID_PAYMENT
  ) a ON a.UUID_PAYMENT=p.UUID_PAYMENT
 WHERE COALESCE(a.assigned,0)<>p.IMPORT;

-- Never treat any result above as permission to execute migration or issue CHARGE.
