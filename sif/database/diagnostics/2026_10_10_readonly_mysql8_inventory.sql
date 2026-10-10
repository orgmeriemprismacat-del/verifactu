-- SIF / PHPMyAdmin read-only physical schema inventory.
-- Execute per target database AFTER selecting the intended schema.
-- No CREATE, ALTER, DROP, INSERT, UPDATE, DELETE, CALL or migration side effects.
-- Save results privately with commit SHA and environment identity. No secrets or personal rows.

SELECT DATABASE() AS selected_database,
       @@hostname AS mysql_hostname,
       @@port AS mysql_port,
       VERSION() AS mysql_version,
       CURRENT_TIMESTAMP AS inspection_at;

SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE,
       IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_KEY
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME,
       SUB_PART, INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME,
       REFERENCED_COLUMN_NAME, ORDINAL_POSITION
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, CONSTRAINT_NAME;

SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS tc
JOIN information_schema.CHECK_CONSTRAINTS AS cc
  ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
  AND tc.CONSTRAINT_TYPE = 'CHECK'
ORDER BY tc.TABLE_NAME, tc.CONSTRAINT_NAME;

SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING,
       EVENT_MANIPULATION, ACTION_ORDER
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;

-- High-risk contract columns (empty rows signal absent tables).
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'course_change_event',
      'course_change_event_legacy_20260915',
      'reconciliation_run',
      'reconciliation_item',
      'sif_version',
      'sif_declaration',
      'sif_version_state',
      'sif_version_activation',
      'sif_seed_migration',
      'novice_secretary_decision_journal',
      'debt_claim_case',
      'debt_claim_event',
      'historical_invoice_legacy_coverage'
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Presence of ledgers only. Follow-up SELECT from the ledger should only be
-- executed after checking that the relevant table exists.
SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('sif_schema_migration', 'sif_seed_migration');

-- Conditionally, ONLY when sif_schema_migration exists:
-- SELECT MIGRATION_FILE, SHA256, APPLIED_AT
-- FROM sif_schema_migration ORDER BY APPLIED_AT, MIGRATION_FILE;
-- Conditionally, ONLY when sif_seed_migration exists:
-- SELECT SEED_FILE, SHA256, APPLIED_AT
-- FROM sif_seed_migration ORDER BY APPLIED_AT, SEED_FILE;
