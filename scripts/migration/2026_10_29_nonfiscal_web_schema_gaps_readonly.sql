-- ONLY READ-ONLY preflight; derive actual DDL from pinned 26 canonical WEB files.
-- As of supplied dump 2026-10-28: 21 absent tables and 9 absent columns.
-- This query does not authorize any ALTER or CREATE or imply DDL is absent now.
SELECT DATABASE() AS selected_schema,VERSION() AS mysql_version;
WITH expected AS (
SELECT 'course_enrollment_attempt_journal' AS table_name
UNION ALL
SELECT 'course_enrollment_pricing_snapshot'
UNION ALL
SELECT 'course_enrollment_stacked_coupon_snapshot'
UNION ALL
SELECT 'course_enrollment_temporal_snapshot'
UNION ALL
SELECT 'discount_documentary_acceptance'
UNION ALL
SELECT 'discount_documentary_projection'
UNION ALL
SELECT 'fact_relation_maintenance_event'
UNION ALL
SELECT 'group_enrollment_attempts'
UNION ALL
SELECT 'sif_legacy_summary_history'
UNION ALL
SELECT 'sif_legacy_summary_state'
UNION ALL
SELECT 'uc002_payment_note_command'
UNION ALL
SELECT 'uc002_payment_note_outbox'
UNION ALL
SELECT 'uc020b_pending_enrollment_request'
UNION ALL
SELECT 'uc020b_web_projection_receipt'
UNION ALL
SELECT 'uc091_group_quote_snapshot'
UNION ALL
SELECT 'uc107_confirmation_reissue_audit'
UNION ALL
SELECT 'uc107_enrollment_receipt'
UNION ALL
SELECT 'usoc_affiliate_enrollment_price_snapshot'
UNION ALL
SELECT 'usoc_enrollment_contract_quote'
UNION ALL
SELECT 'usoc_enrollment_quote_revocation'
UNION ALL
SELECT 'usoc_secretary_denial_offer'
)
SELECT e.table_name, t.ENGINE, t.TABLE_COLLATION,
 CASE WHEN t.TABLE_NAME IS NULL THEN 'MISSING_REVIEW_CANONICAL_DDL'
      ELSE 'PRESENT_VERIFY_FULL_SHAPE' END AS status
FROM expected AS e
LEFT JOIN information_schema.TABLES AS t
 ON t.TABLE_SCHEMA='web_dev' AND t.TABLE_NAME=e.table_name
ORDER BY e.table_name;
WITH expected AS (
SELECT 'descomptes' AS table_name, 'USOC_APPROVAL_REF' AS column_name
UNION ALL
SELECT 'descomptes', 'USOC_APPROVED_BY'
UNION ALL
SELECT 'descomptes', 'USOC_CONTRACT_REF'
UNION ALL
SELECT 'descomptes', 'USOC_COURSE_YEAR'
UNION ALL
SELECT 'descomptes', 'USOC_PAYMENT_MODEL'
UNION ALL
SELECT 'inscripcions', 'PAIS_EMISSOR_DOCUMENT'
UNION ALL
SELECT 'inscripcions', 'TIPUS_DOCUMENT'
UNION ALL
SELECT 'inscripcions', 'USOC_PAYMENT_MODEL'
UNION ALL
SELECT 'web_sif_integration_outbox', 'SOURCE_SNAPSHOT_JSON'
)
SELECT e.table_name,e.column_name,col.COLUMN_TYPE,col.IS_NULLABLE,
 col.COLLATION_NAME,col.COLUMN_DEFAULT,
 CASE WHEN col.COLUMN_NAME IS NULL THEN 'MISSING_CANONICAL_ADD_COLUMN'
      ELSE 'PRESENT_COMPARE_TYPE_AND_INDEX' END AS status
FROM expected e
LEFT JOIN information_schema.COLUMNS col ON col.TABLE_SCHEMA='web_dev'
 AND col.TABLE_NAME=e.table_name AND col.COLUMN_NAME=e.column_name
ORDER BY e.table_name,e.column_name;
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME IN
 ('inscripcions','descomptes','web_sif_integration_outbox','idpag_sequence','fact_rels');
