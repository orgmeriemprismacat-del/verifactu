-- 28/10/2026 · SIF physical schema audit. SELECT-ONLY, safe in phpMyAdmin.
-- Run in a private authorized sif_dev session and export aggregate/metadata
-- results outside Git. No DDL/DML. A prior 13/10 dump is NOT current state.
-- Baseline: main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a
-- Compare the full ledger with all 119 local SQL SHA256 using the separate
-- offline catalog tool; a count of 119 alone does not prove schema conformance.

SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version,
       @@SESSION.sql_mode AS sql_mode,
       @@SESSION.foreign_key_checks AS fk_checks,
       @@transaction_isolation AS isolation_level,
       CASE WHEN DATABASE() = 'sif_dev' THEN 'EXPECTED_DEV'
            ELSE 'STOP_WRONG_DATABASE' END AS environment_gate;

WITH expected AS (
  SELECT 'sif_schema_migration' AS name UNION ALL
  SELECT 'sif_seed_migration' UNION ALL
  SELECT 'factura' UNION ALL
  SELECT 'factura_linia' UNION ALL
  SELECT 'factura_rectificacio' UNION ALL
  SELECT 'factura_registres' UNION ALL
  SELECT 'fiscal_queue' UNION ALL
  SELECT 'fiscal_chain_state' UNION ALL
  SELECT 'fiscal_sequence' UNION ALL
  SELECT 'factura_documents' UNION ALL
  SELECT 'fact_rels' UNION ALL
  SELECT 'historical_invoice_legacy_coverage' UNION ALL
  SELECT 'payment_transaction' UNION ALL
  SELECT 'payment_allocation' UNION ALL
  SELECT 'credit_balance' UNION ALL
  SELECT 'redsys_payment_intent' UNION ALL
  SELECT 'redsys_callback_queue' UNION ALL
  SELECT 'redsys_notifications' UNION ALL
  SELECT 'commercial_operation' UNION ALL
  SELECT 'commercial_operation_line' UNION ALL
  SELECT 'commercial_operation_party' UNION ALL
  SELECT 'operation_line_invoice_link' UNION ALL
  SELECT 'web_invoice_relation_outbox' UNION ALL
  SELECT 'web_invoice_relation_projection_event' UNION ALL
  SELECT 'commercial_course_invoice_coverage' UNION ALL
  SELECT 'course_payment_fiscal_allocation' UNION ALL
  SELECT 'commercial_operation_line_recipient' UNION ALL
  SELECT 'shared_recipient_payment_request' UNION ALL
  SELECT 'reconciliation_run' UNION ALL
  SELECT 'reconciliation_item' UNION ALL
  SELECT 'enrollment_import_run' UNION ALL
  SELECT 'enrollment_import_item'
)
SELECT e.name AS expected_table,
       COALESCE(t.ENGINE, 'MISSING') AS physical_engine,
       t.TABLE_COLLATION,
       CASE WHEN t.TABLE_NAME IS NULL THEN 'MISSING'
            WHEN t.ENGINE <> 'InnoDB' THEN 'WRONG_ENGINE'
            ELSE 'PRESENT' END AS verdict
FROM expected AS e
LEFT JOIN information_schema.TABLES AS t
  ON t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = e.name
ORDER BY e.name;

-- Complete physical DDL inventory: export privately (metadata only).
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME;
SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE,
       DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA,
       CHARACTER_SET_NAME, COLLATION_NAME, COLUMN_KEY
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, ORDINAL_POSITION;
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX,
       COLUMN_NAME, SUB_PART, COLLATION, INDEX_TYPE
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME,
       ORDINAL_POSITION
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;
SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, tc.CONSTRAINT_TYPE,
       cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS tc
LEFT JOIN information_schema.CHECK_CONSTRAINTS AS cc
  ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
ORDER BY tc.TABLE_NAME, tc.CONSTRAINT_NAME;
SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING,
       EVENT_MANIPULATION, ACTION_STATEMENT
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;

-- UC-010 partially applied DDL may exist without a valid ledger entry.
-- The following is structural evidence, NOT a license to backfill the ledger.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
  AND (TABLE_NAME LIKE 'sif_version%'
       OR TABLE_NAME LIKE 'reconciliation_%'
       OR TABLE_NAME='historical_invoice_legacy_coverage')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('reconciliation_run','reconciliation_item',
    'historical_invoice_legacy_coverage','factura','fact_rels',
    'payment_transaction','payment_allocation','fiscal_queue')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- ONLY if the ledger exists, run the separate DATA diagnostic's ledger query.
-- If any applied SHA differs or is unknown: STOP; never change old .sql.
