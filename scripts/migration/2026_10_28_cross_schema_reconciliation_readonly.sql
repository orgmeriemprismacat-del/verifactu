-- 28/10/2026 · WEB_DEV / GESTIO_DEV / SIF_DEV, SELECT-ONLY.
-- Optional same-MySQL-server comparison. Run ONLY where the DBA confirmed
-- SELECT permissions on all THREE schemas, after their schema preflights.
-- If any schema resides on a different server, DO NOT rewrite this into
-- unauthorized credentials/cross-host joins: privately export *aggregates*
-- and explicit legacy-id/UUID mapping evidence for offline comparison.
-- Neither a group membership nor declared payment method is settlement
-- evidence or an individual right to receive a fiscal document.
SELECT DATABASE() AS active_database, VERSION() AS mysql_version;
SELECT TABLE_SCHEMA,TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','gestio_dev','sif_dev')
 AND TABLE_NAME IN ('inscripcions','respGrups','fact_rels','factures',
                    'factura','factura_linia','historical_invoice_legacy_coverage',
                    'payment_transaction','payment_allocation')
ORDER BY TABLE_SCHEMA,TABLE_NAME;

-- Totals FROM EACH authority separately: no fan-out from joining 1:N maps.
SELECT COUNT(*) AS gestio_legacy_invoice_rows,
       COALESCE(SUM(`import`),0) AS gestio_legacy_invoice_amount
FROM gestio_dev.factures;
SELECT COUNT(*) AS sif_historical_invoice_rows,
       COALESCE(SUM(TOTAL),0) AS sif_historical_amount
FROM sif_dev.factura
WHERE ESTAT_FACTURA='HISTORICAL' AND ESTAT_AEAT='NO_VERIFACTU';
SELECT COUNT(*) AS web_enrollment_rows,
       COUNT(DISTINCT CASE WHEN IDPAG>0 THEN IDPAG END) AS idpag_count
FROM web_dev.inscripcions;
SELECT COUNT(*) AS web_group_bridge_rows
FROM web_dev.fact_rels;

-- Historical origin coverage: source ID exactly, NEVER infer from matching
-- amount, billing name, date, course or FACTURA_RELACIONADA alone.
SELECT g.id AS gestio_legacy_invoice_id,
       COALESCE(m.relation_rows,0) AS sif_relation_rows,
       COALESCE(m.invoice_uuids,0) AS distinct_sif_uuids,
       m.historical_target_rows
FROM gestio_dev.factures AS g
LEFT JOIN (
 SELECT r.SOURCE_ID,
        COUNT(*) AS relation_rows,
        COUNT(DISTINCT r.UUID_FACTURA) AS invoice_uuids,
        SUM(CASE WHEN f.ESTAT_FACTURA='HISTORICAL'
                      AND f.ESTAT_AEAT='NO_VERIFACTU'
                  THEN 1 ELSE 0 END) AS historical_target_rows
 FROM sif_dev.fact_rels AS r
 LEFT JOIN sif_dev.factura AS f ON f.UUID_FACTURA=r.UUID_FACTURA
 WHERE r.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
 GROUP BY r.SOURCE_ID
) AS m ON m.SOURCE_ID=g.id
WHERE m.SOURCE_ID IS NULL
   OR m.relation_rows<>1
   OR m.invoice_uuids<>1
   OR m.historical_target_rows<>1
ORDER BY g.id;

-- SIF legacy origins not present in the authorized gestio_dev source.
SELECT r.SOURCE_ID AS sif_historical_source_id,
       COUNT(*) AS relation_rows,
       COUNT(DISTINCT r.UUID_FACTURA) AS invoice_uuids
FROM sif_dev.fact_rels AS r
LEFT JOIN gestio_dev.factures AS g ON g.id=r.SOURCE_ID
WHERE r.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND g.id IS NULL
GROUP BY r.SOURCE_ID
ORDER BY r.SOURCE_ID;

-- For singleton 1:1 records only: classification, amount and electronic
-- invoice flag can be compared, NEVER rewritten automatically.
SELECT g.id AS legacy_invoice_id,
       g.`num` AS legacy_number,
       g.`import` AS legacy_amount,
       g.E_FACT AS legacy_electronic_flag,
       f.UUID_FACTURA,
       f.NUM_VISIBLE,
       f.TOTAL AS sif_amount,
       f.E_FACT AS sif_electronic_flag,
       f.EMESA_ABANS_COBRAMENT AS separate_before_payment_flag,
       f.ESTAT_FACTURA,f.ESTAT_AEAT,
       CASE WHEN g.`import` IS NOT NULL
                  AND ABS(g.`import`-f.TOTAL)>=0.01
            THEN 'REVIEW_TOTAL_MISMATCH'
            WHEN NOT (g.E_FACT <=> f.E_FACT)
            THEN 'REVIEW_ELECTRONIC_FLAG'
            ELSE 'MATCHED_FIELDS_NOT_FULLY_RECONCILED' END AS review_class
FROM gestio_dev.factures AS g
JOIN sif_dev.fact_rels AS r
  ON r.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND r.SOURCE_ID=g.id
JOIN sif_dev.factura AS f ON f.UUID_FACTURA=r.UUID_FACTURA
WHERE (SELECT COUNT(*) FROM sif_dev.fact_rels AS one
       WHERE one.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
         AND one.SOURCE_ID=g.id)=1
ORDER BY g.id;

-- SIF per-enrollment origin references are authoritative, unlike the WEB
-- group-level bridge. A blank WEB ENTITAT is explicitly allowed.
SELECT s.UUID_FACTURA,s.SOURCE_ID AS sif_enrollment_id,
       s.FACTURA_RELACIONADA AS sif_business_group,
       i.ID AS web_enrollment_id,
       i.FACTURA_RELACIONADA AS web_business_group,
       CASE WHEN i.ID IS NULL THEN 'WEB_ENROLLMENT_MISSING'
            WHEN s.FACTURA_RELACIONADA IS NOT NULL
             AND NOT(s.FACTURA_RELACIONADA <=> i.FACTURA_RELACIONADA)
            THEN 'BUSINESS_GROUP_CONFLICT'
            ELSE 'ORIGIN_PRESENT_REVIEW_GROUP' END AS review_class
FROM sif_dev.fact_rels AS s
LEFT JOIN web_dev.inscripcions AS i ON i.ID=s.SOURCE_ID
WHERE s.SOURCE_TYPE='INSCRIPCIO'
  AND (i.ID IS NULL
       OR (s.FACTURA_RELACIONADA IS NOT NULL
           AND NOT(s.FACTURA_RELACIONADA <=> i.FACTURA_RELACIONADA)))
ORDER BY s.UUID_FACTURA,s.SOURCE_ID;

-- Bridge document UUID must exist, with document type derived from fiscal
-- type. PENDING state is a separate synchronization backlog, NOT a source
-- invoice still waiting to be migrated.
SELECT w.ID AS web_bridge_id,w.FACTURA_RELACIONADA,
       w.SIF_UUID_FACTURA,w.TIPUS_DOCUMENT,w.SYNC_STATE,
       f.UUID_FACTURA AS target_uuid,
       f.TIPUS_FACTURA AS fiscal_type,f.ESTAT_FACTURA,
       CASE WHEN f.UUID_FACTURA IS NULL THEN 'SIF_DOCUMENT_MISSING'
            WHEN (w.TIPUS_DOCUMENT='INVOICE' AND f.TIPUS_FACTURA LIKE 'R%')
              OR (w.TIPUS_DOCUMENT='RECTIFICATIVA' AND f.TIPUS_FACTURA NOT LIKE 'R%')
              THEN 'DOCUMENT_TYPE_CONFLICT'
            ELSE 'NOT_A_PERSONAL_ENTITLEMENT' END AS review_class
FROM web_dev.fact_rels AS w
LEFT JOIN sif_dev.factura AS f
  ON LOWER(f.UUID_FACTURA)=LOWER(w.SIF_UUID_FACTURA)
WHERE f.UUID_FACTURA IS NULL
   OR (w.TIPUS_DOCUMENT='INVOICE' AND f.TIPUS_FACTURA LIKE 'R%')
   OR (w.TIPUS_DOCUMENT='RECTIFICATIVA' AND f.TIPUS_FACTURA NOT LIKE 'R%')
ORDER BY w.ID;

-- Groups do not establish per-student fiscal attribution; this SELECT only
-- identifies groups which have no matching enrollment, not who may view PDF.
SELECT w.FACTURA_RELACIONADA, COUNT(*) AS bridge_rows
FROM web_dev.fact_rels AS w
WHERE NOT EXISTS (SELECT 1 FROM web_dev.inscripcions AS i
                  WHERE i.FACTURA_RELACIONADA=w.FACTURA_RELACIONADA)
GROUP BY w.FACTURA_RELACIONADA;

-- Legacy log sources: presence only; not evidence of financial operations.
SELECT TABLE_SCHEMA,TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_NAME IN ('factura_log','session_log','reg_pagament',
                     'facts_rels','fact_rels')
ORDER BY TABLE_SCHEMA,TABLE_NAME;
