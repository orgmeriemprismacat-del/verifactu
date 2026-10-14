-- F-02 / UC-014a. MySQL 8 READ ONLY. Run against the intended WEB
-- environment (web_dev, web_pre, or web). NEVER run against SIF or gestio.
-- The historical 13/10 dump is already populated: this is NOT a migration.
-- This file has no INSERT/UPDATE/DELETE/DDL and never marks VERIFIED.
-- Queries below assume WEB tables are present; use the first schema inventory
-- before continuing. Preserve result sets as dated evidence.

SELECT DATABASE() AS inspected_web_schema, CURRENT_TIMESTAMP AS inspected_at;

-- Presence and engine required for atomic WEB projection.
SELECT required.TABLE_NAME AS required_table,
       COALESCE(t.ENGINE, 'MISSING') AS engine,
       t.TABLE_ROWS AS estimated_rows
FROM (
    SELECT 'inscripcions' AS TABLE_NAME UNION ALL
    SELECT 'informacio' UNION ALL
    SELECT 'info_taller' UNION ALL
    SELECT 'preu' UNION ALL
    SELECT 'fact_rels' UNION ALL
    SELECT 'web_sif_resource_link'
) AS required
LEFT JOIN information_schema.TABLES t
  ON t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = required.TABLE_NAME
ORDER BY required.TABLE_NAME;

-- Confirm the actual source and link columns, not only candidate SQL.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
     (TABLE_NAME = 'inscripcions' AND COLUMN_NAME IN
       ('ID','IDPAG','DNI','CURS','ANY','MES','TIPUS_INSC','INSC CURS','FACTURA_RELACIONADA','A_PAGAR','PAGAMENT','FRACCIONAT','FRACCIO'))
     OR (TABLE_NAME = 'fact_rels' AND COLUMN_NAME IN
       ('FACTURA_RELACIONADA','SIF_UUID_FACTURA','TIPUS_DOCUMENT','SYNC_STATE','IDEMPOTENCY_KEY'))
     OR (TABLE_NAME = 'web_sif_resource_link' AND COLUMN_NAME IN
       ('SOURCE_KIND','SOURCE_ID','SIF_RESOURCE_KIND','SIF_RESOURCE_UUID','RELATION_KIND'))
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- A workshop code must not silently choose between multiple active editions.
SELECT CODI_CURS, COUNT(*) AS active_editions,
       GROUP_CONCAT(CONCAT(ANY, '-', MES, ':', DATE(DATAI)) ORDER BY DATAI SEPARATOR ' | ') AS edition_keys
FROM info_taller
WHERE ESTAT = 1 AND DATAI >= CURRENT_DATE
GROUP BY CODI_CURS HAVING COUNT(*) > 1;

-- Same-person/same-edition TALLER duplicates that precede the GET_LOCK guard.
SELECT CURS, `ANY`, MES,
       UPPER(REPLACE(REPLACE(REPLACE(DNI, ' ', ''), '-', ''), '.', '')) AS normalized_document,
       COUNT(*) AS active_enrollments, GROUP_CONCAT(ID ORDER BY ID) AS enrollment_ids
FROM inscripcions
WHERE TIPUS_INSC = 'T' AND UPPER(`INSC CURS`) <> 'D'
GROUP BY CURS, `ANY`, MES, normalized_document HAVING COUNT(*) > 1;

-- Nonunique IDPAG prevents unambiguous intent and payment reconciliation.
SELECT IDPAG, COUNT(*) AS workshop_rows, GROUP_CONCAT(ID ORDER BY ID) AS enrollment_ids
FROM inscripcions
WHERE TIPUS_INSC = 'T' AND IDPAG IS NOT NULL
GROUP BY IDPAG HAVING COUNT(*) > 1;

-- Existing fractional records are historical/exception cases, not proof
-- that the current full-balance SIF checkout handles fractional payments.
SELECT ID, IDPAG, CURS, `ANY`, MES, A_PAGAR, PAGAMENT, FRACCIONAT
FROM inscripcions
WHERE TIPUS_INSC = 'T'
  AND (FRACCIONAT <> 0 OR PAGAMENT < 0 OR PAGAMENT > A_PAGAR)
ORDER BY ID LIMIT 200;

-- Duplicate (group, SIF invoice UUID) even if the keys differ historically.
SELECT FACTURA_RELACIONADA, LOWER(SIF_UUID_FACTURA) AS invoice_uuid,
       COUNT(*) AS relation_count,
       GROUP_CONCAT(ID ORDER BY ID) AS relation_ids
FROM fact_rels
GROUP BY FACTURA_RELACIONADA, invoice_uuid HAVING COUNT(*) > 1;

-- One SIF invoice mapped to several unrelated WEB groups needs authorized
-- reconciliation, never automatic VERIFICATION or a second fiscal document.
SELECT LOWER(SIF_UUID_FACTURA) AS invoice_uuid,
       COUNT(DISTINCT FACTURA_RELACIONADA) AS group_count,
       GROUP_CONCAT(DISTINCT FACTURA_RELACIONADA ORDER BY FACTURA_RELACIONADA) AS groups
FROM fact_rels
GROUP BY invoice_uuid HAVING COUNT(DISTINCT FACTURA_RELACIONADA) > 1;

-- Previously VERIFIED records whose group does not exist in the current
-- WEB inscriptions snapshot are evidence to inspect, not rows to auto-fix.
SELECT r.ID, r.FACTURA_RELACIONADA, r.SIF_UUID_FACTURA, r.SYNC_STATE
FROM fact_rels r
WHERE r.SYNC_STATE = 'VERIFIED'
  AND NOT EXISTS (
    SELECT 1 FROM inscripcions i WHERE i.FACTURA_RELACIONADA = r.FACTURA_RELACIONADA
  )
ORDER BY r.ID LIMIT 200;

-- Duplicate direct TALLER links despite the expected WEB unique index.
SELECT SOURCE_ID, LOWER(SIF_RESOURCE_UUID) AS invoice_uuid,
       COUNT(*) AS duplicate_links
FROM web_sif_resource_link
WHERE SOURCE_KIND = 'INSCRIPCIO'
  AND SIF_RESOURCE_KIND = 'FACTURA'
  AND RELATION_KIND = 'ORIGIN'
GROUP BY SOURCE_ID, invoice_uuid HAVING COUNT(*) > 1;

-- Schema-specific uniques/indices can differ from historical dump.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions','fact_rels','web_sif_resource_link')
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
ORDER BY TABLE_NAME, INDEX_NAME;
