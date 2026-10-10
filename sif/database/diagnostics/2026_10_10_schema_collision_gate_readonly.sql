-- PRISMA / VERI*FACTU: contract collisions. SELECT-ONLY diagnostic, MySQL 8.
-- Select sif_dev, sif_test, sif_pre or factures in phpMyAdmin first.
-- In production, do not run DDL; this metadata inspection is read-only.
-- Expected schema map: PAY dev=sif_dev, test=sif_test, pre=sif_pre, prod=factures.
-- GO/NO-GO: this file only gives structural evidence; does NOT authorize migrations.

SELECT DATABASE() AS selected_schema,
       CASE WHEN DATABASE() IN ('sif_dev','sif_test','sif_pre','factures')
            THEN 'SIF_SCHEMA_NAME_CONFIRMED'
            ELSE 'STOP_WRONG_SCHEMA' END AS safety_gate;

-- Course changes: September legacy UUID_CHANGE is NOT compatible with
-- the October orchestration's UUID_EVENT referenced by FKs.
SELECT
 CASE WHEN SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME='UUID_EVENT') > 0
            AND SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME='UUID_CHANGE') = 0
      THEN 'ORCHESTRATION_SHAPE_VISIBLE'
      WHEN SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME='UUID_CHANGE') > 0
            AND SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME='UUID_EVENT') = 0
      THEN 'STOP_LEGACY_UUID_CHANGE_ONLY'
      WHEN SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME IN ('UUID_CHANGE','UUID_EVENT')) = 0
      THEN 'STOP_TABLE_MISSING_OR_NOT_VISIBLE'
      ELSE 'STOP_AMBIGUOUS_SHAPE'
 END AS course_change_event_shape,
 MAX(TABLE_NAME='course_change_event_legacy_20260915') AS legacy_archive_has_columns,
 SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME='UUID_CHANGE') AS source_uuid_change_columns,
 SUM(TABLE_NAME='course_change_event' AND COLUMN_NAME='UUID_EVENT') AS source_uuid_event_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('course_change_event','course_change_event_legacy_20260915');

-- Baseline September reconciliation_run must be treated as source of truth
-- until a validated ADDITIVE migration reconciles alternative October CREATE.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (TABLE_NAME='reconciliation_run' AND COLUMN_NAME IN
     ('ID','UUID_RUN','IDEMPOTENCY_KEY','STARTED_BY','CORRELATION_ID','INPUT_HASH'))
    OR
    (TABLE_NAME='reconciliation_item' AND COLUMN_NAME IN
     ('ID','UUID_ITEM','UUID_RUN','RESOLVED_BY','RESOLVED_AT',
      'SOURCE_REFERENCE','UUID_FACTURA','UUID_PAYMENT','RESOLUTION_STATUS'))
  )
ORDER BY TABLE_NAME, FIELD(COLUMN_NAME,
    'ID','UUID_RUN','IDEMPOTENCY_KEY','STARTED_BY','CORRELATION_ID',
    'INPUT_HASH','UUID_ITEM','RESOLVED_BY','RESOLVED_AT','SOURCE_REFERENCE',
    'UUID_FACTURA','UUID_PAYMENT','RESOLUTION_STATUS');

-- Confirm presence of exact FK and index definitions, not just columns.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('course_change_event','reconciliation_run','reconciliation_item')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME,
       REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('course_change_event','reconciliation_run','reconciliation_item')
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('course_change_event','course_change_event_legacy_20260915',
                     'reconciliation_run','reconciliation_item','sif_schema_migration')
ORDER BY TABLE_NAME;

-- Confirm the migration ledger separately IF it exists:
-- SELECT MIGRATION_FILE, SHA256, APPLIED_AT
-- FROM sif_schema_migration ORDER BY APPLIED_AT, MIGRATION_FILE;
