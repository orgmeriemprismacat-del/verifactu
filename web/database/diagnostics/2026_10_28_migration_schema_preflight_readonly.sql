-- 28/10/2026 · WEB-DEV DDL inspection, SELECT-ONLY, phpMyAdmin.
-- This is a field-level physical inventory; do NOT equate file presence with
-- applied SQL. No SIF MigrationRunner ledger exists for WEB migrations.
-- Export the metadata privately for comparison with the versioned candidate
-- schema and all 26 WEB migrations from main.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version,
       @@SESSION.sql_mode AS sql_mode,
       @@SESSION.foreign_key_checks AS fk_checks,
       CASE WHEN DATABASE()='web_dev' THEN 'EXPECTED_DEV'
            ELSE 'STOP_WRONG_DATABASE' END AS environment_gate;

WITH expected AS (
 SELECT 'cursos' AS name UNION ALL
 SELECT 'inscripcions' UNION ALL
 SELECT 'respGrups' UNION ALL
 SELECT 'promocions' UNION ALL
 SELECT 'fact_rels' UNION ALL
 SELECT 'idpag_sequence' UNION ALL
 SELECT 'course_enrollment_pricing_snapshot' UNION ALL
 SELECT 'course_enrollment_temporal_snapshot' UNION ALL
 SELECT 'course_enrollment_stacked_coupon_snapshot' UNION ALL
 SELECT 'group_enrollment_attempts' UNION ALL
 SELECT 'course_enrollment_attempt_journal' UNION ALL
 SELECT 'uc107_enrollment_receipt' UNION ALL
 SELECT 'usoc_enrollment_contract_quote' UNION ALL
 SELECT 'usoc_secretary_denial_offer' UNION ALL
 SELECT 'discount_documentary_projection' UNION ALL
 SELECT 'discount_documentary_acceptance' UNION ALL
 SELECT 'usoc_affiliate_enrollment_price_snapshot' UNION ALL
 SELECT 'uc091_group_quote_snapshot' UNION ALL
 SELECT 'web_sif_integration_outbox' UNION ALL
 SELECT 'fact_relation_maintenance_event'
)
SELECT e.name AS expected_table,
       COALESCE(t.ENGINE,'MISSING') AS physical_engine,t.TABLE_COLLATION,
       CASE WHEN t.TABLE_NAME IS NULL THEN 'MISSING'
            WHEN t.ENGINE<>'InnoDB' THEN 'WRONG_ENGINE'
            ELSE 'PRESENT' END AS verdict
FROM expected AS e
LEFT JOIN information_schema.TABLES AS t
 ON t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=e.name
ORDER BY e.name;

SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,
       DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
       CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_KEY
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()
ORDER BY TABLE_NAME,CONSTRAINT_NAME;
SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,
       EVENT_MANIPULATION,ACTION_STATEMENT
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME;

-- The candidate unique group-document key must NOT be added twice.
-- Every unique key's full ordered column list is included below.
SELECT TABLE_NAME,INDEX_NAME,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columns_in_order
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME='fact_rels' AND NON_UNIQUE=0
GROUP BY TABLE_NAME,INDEX_NAME ORDER BY INDEX_NAME;

-- Critical old-legacy fields (space-containing names are physical columns).
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND ((TABLE_NAME='inscripcions' AND COLUMN_NAME IN
    ('ID','ANY','IDPAG','FACTURA_RELACIONADA','ENTITAT',
     'A_PAGAR','PAGAMENT','FRACCIONAT','TIPUS_DESC',
     'VALID_DESC','TIPUS_INSC','forma_pagament','E_FACT'))
  OR (TABLE_NAME='fact_rels' AND COLUMN_NAME IN
    ('FACTURA_RELACIONADA','SIF_UUID_FACTURA','SYNC_STATE',
     'TIPUS_DOCUMENT','IDEMPOTENCY_KEY'))
  OR (TABLE_NAME='idpag_sequence' AND COLUMN_NAME IN ('ID','LAST_IDPAG')))
ORDER BY TABLE_NAME,ORDINAL_POSITION;
-- NOTE: WEB inscripcions intentionally has NO E_FACT in the reviewed DDL;
-- no row for E_FACT is normal and must not be interpreted as a missing change.
