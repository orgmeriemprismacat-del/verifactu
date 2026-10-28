-- 4BD snapshot 2026-10-28: read-only PRE/POST FLIGHT. No DDL or DML.
-- MySQL 8.0+, connect with SELECT/information_schema privileges.
-- Never infer migration readiness from a simple table/column existence check.
SELECT TABLE_SCHEMA,COUNT(*) AS physical_tables
  FROM information_schema.TABLES WHERE TABLE_TYPE='BASE TABLE'
   AND TABLE_SCHEMA IN ('web_dev','gestio_dev','intra_dev','sif_dev')
 GROUP BY TABLE_SCHEMA ORDER BY TABLE_SCHEMA;

WITH expected (schema_name,table_name,column_name,expected_type) AS (
  SELECT 'web_dev', 'course_enrollment_pricing_snapshot', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'group_enrollment_attempts', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'fact_relation_maintenance_event', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'sif_legacy_summary_state', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'sif_legacy_summary_history', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'course_enrollment_attempt_journal', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'course_enrollment_temporal_snapshot', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc020b_web_projection_receipt', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc107_confirmation_reissue_audit', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc107_enrollment_receipt', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'usoc_enrollment_contract_quote', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'usoc_enrollment_quote_revocation', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'usoc_secretary_denial_offer', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'discount_documentary_projection', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'discount_documentary_acceptance', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'course_enrollment_stacked_coupon_snapshot', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'usoc_affiliate_enrollment_price_snapshot', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc020b_pending_enrollment_request', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc002_payment_note_command', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc002_payment_note_outbox', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'uc091_group_quote_snapshot', NULL, 'TABLE'
  UNION ALL
  SELECT 'gestio_dev', 'legacy_facts_rels_snapshot', NULL, 'TABLE'
  UNION ALL
  SELECT 'web_dev', 'descomptes', 'USOC_PAYMENT_MODEL', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'descomptes', 'USOC_COURSE_YEAR', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'descomptes', 'USOC_CONTRACT_REF', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'descomptes', 'USOC_APPROVAL_REF', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'descomptes', 'USOC_APPROVED_BY', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'inscripcions', 'USOC_PAYMENT_MODEL', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'inscripcions', 'TIPUS_DOCUMENT', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'inscripcions', 'PAIS_EMISSOR_DOCUMENT', 'COLUMN'
  UNION ALL
  SELECT 'web_dev', 'web_sif_integration_outbox', 'SOURCE_SNAPSHOT_JSON', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'aeat_submission_attempt', 'RELEASE_ID', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'enrollment_fund_movement', 'SOURCE_UUID_FACTURA', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'enrollment_fund_movement', 'DESTINATION_UUID_FACTURA', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'notification_outbox', 'CANCELLED_AT', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'notification_outbox', 'CANCEL_REASON', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'usoc_lifecycle_execution', 'ACTIVE_COURSE_CHANGE_KEY', 'COLUMN'
  UNION ALL
  SELECT 'sif_dev', 'usoc_validation_decision', 'ACTIVE_ID_INSC', 'COLUMN'
)
SELECT e.schema_name,e.table_name,e.column_name,e.expected_type,
       CASE WHEN e.expected_type='TABLE' AND t.TABLE_NAME IS NOT NULL THEN 'PRESENT'
            WHEN e.expected_type='COLUMN' AND c.COLUMN_NAME IS NOT NULL THEN 'PRESENT'
            ELSE 'MISSING' END AS physical_state
FROM expected e
 LEFT JOIN information_schema.TABLES t
   ON t.TABLE_SCHEMA=e.schema_name AND t.TABLE_NAME=e.table_name AND t.TABLE_TYPE='BASE TABLE'
 LEFT JOIN information_schema.COLUMNS c
   ON c.TABLE_SCHEMA=e.schema_name AND c.TABLE_NAME=e.table_name AND c.COLUMN_NAME=e.column_name
ORDER BY e.schema_name,e.expected_type,e.table_name,e.column_name;

-- The physical course_change_event is already present but has a different canonical
-- model than historic 2026_10_04_000035. NO dynamic ALTER for those 14 alleged missing cols.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='sif_dev'
  AND TABLE_NAME='course_change_event' ORDER BY ORDINAL_POSITION;

-- Permission and runtime checks, separately with the corresponding credentials:
-- SELECT MIGRATION_FILE,SHA256 FROM sif_dev.sif_schema_migration ORDER BY MIGRATION_FILE;
-- SELECT COUNT(*) FROM intra_dev.usuaris; SELECT COUNT(*) FROM intra_dev.rols;
-- SELECT COUNT(*) FROM intra_dev.intra_user_role;
-- SELECT COUNT(*) FROM intra_dev.notificacions;
-- This file intentionally does NOT INSERT seed users or manufacture SIF migration ledger rows.
