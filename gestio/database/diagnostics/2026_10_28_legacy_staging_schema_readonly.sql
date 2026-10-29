-- GESTIO_DEV · old commercial fiscal documents and facts_rels staging.
-- SELECT ONLY; compatible with phpMyAdmin metadata inventory.
-- The staging table is legacy_facts_rels_snapshot; it is NOT
-- web_dev.fact_rels or sif_dev.fact_rels. No direct merge of these tables.
SELECT DATABASE() AS selected_schema,
       CASE WHEN DATABASE()='gestio_dev' THEN 'EXPECTED_DEV'
            ELSE 'STOP_WRONG_DATABASE' END AS gate;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('factures','legacy_facts_rels_snapshot',
                     'cobraments','dates_cobraments')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,
       COLUMN_DEFAULT,CHARACTER_SET_NAME,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('factures','legacy_facts_rels_snapshot',
                     'cobraments','dates_cobraments')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('factures','legacy_facts_rels_snapshot')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
-- Run the complementary *data* diagnostic only if both staging and factures
-- exist. Absence of staging requires a source provenance decision, not a
-- synthetic copy of WEB fact_rels or a new SIF fiscal record.
