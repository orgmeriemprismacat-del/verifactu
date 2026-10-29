-- SELECT-only, compatible amb phpMyAdmin/MySQL 8.0+.
-- Seleccionar explícitament la BD; no USE, SET, DDL, dades personals ni comptadors.
-- ABSENT/PRESENT només comprova presència. L'equivalència física la valida el runner.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version,
       @@character_set_database AS database_charset, @@collation_database AS database_collation,
       @@SESSION.sql_mode AS session_sql_mode,
       @@character_set_client AS client_charset, @@collation_connection AS connection_collation;

SELECT expected.expected_table,
       CASE WHEN actual.TABLE_NAME IS NULL THEN 'ABSENT' ELSE 'PRESENT_REQUIRES_PHYSICAL_COMPARISON' END AS presence
FROM (
SELECT 'course_enrollment_pricing_snapshot' AS expected_table
UNION ALL
SELECT 'group_enrollment_attempts' AS expected_table
UNION ALL
SELECT 'fact_relation_maintenance_event' AS expected_table
UNION ALL
SELECT 'sif_legacy_summary_state' AS expected_table
UNION ALL
SELECT 'sif_legacy_summary_history' AS expected_table
UNION ALL
SELECT 'course_enrollment_attempt_journal' AS expected_table
UNION ALL
SELECT 'course_enrollment_temporal_snapshot' AS expected_table
UNION ALL
SELECT 'uc020b_web_projection_receipt' AS expected_table
UNION ALL
SELECT 'uc107_confirmation_reissue_audit' AS expected_table
UNION ALL
SELECT 'uc107_enrollment_receipt' AS expected_table
UNION ALL
SELECT 'usoc_enrollment_contract_quote' AS expected_table
UNION ALL
SELECT 'usoc_enrollment_quote_revocation' AS expected_table
UNION ALL
SELECT 'usoc_secretary_denial_offer' AS expected_table
UNION ALL
SELECT 'discount_documentary_projection' AS expected_table
UNION ALL
SELECT 'discount_documentary_acceptance' AS expected_table
UNION ALL
SELECT 'course_enrollment_stacked_coupon_snapshot' AS expected_table
UNION ALL
SELECT 'usoc_affiliate_enrollment_price_snapshot' AS expected_table
UNION ALL
SELECT 'uc020b_pending_enrollment_request' AS expected_table
UNION ALL
SELECT 'uc002_payment_note_command' AS expected_table
UNION ALL
SELECT 'uc002_payment_note_outbox' AS expected_table
UNION ALL
SELECT 'uc091_group_quote_snapshot' AS expected_table
) AS expected
LEFT JOIN information_schema.TABLES AS actual
 ON actual.TABLE_SCHEMA=DATABASE() AND actual.TABLE_NAME=expected.expected_table
ORDER BY expected.expected_table;

SELECT expected.expected_table, expected.expected_column,
       CASE WHEN actual.COLUMN_NAME IS NULL THEN 'ABSENT' ELSE 'PRESENT_REQUIRES_PHYSICAL_COMPARISON' END AS presence,
       actual.COLUMN_TYPE, actual.IS_NULLABLE, actual.COLUMN_DEFAULT,
       actual.CHARACTER_SET_NAME, actual.COLLATION_NAME, actual.EXTRA
FROM (
SELECT 'inscripcions' AS expected_table, 'USOC_PAYMENT_MODEL' AS expected_column
UNION ALL
SELECT 'descomptes' AS expected_table, 'USOC_PAYMENT_MODEL' AS expected_column
UNION ALL
SELECT 'descomptes' AS expected_table, 'USOC_COURSE_YEAR' AS expected_column
UNION ALL
SELECT 'descomptes' AS expected_table, 'USOC_CONTRACT_REF' AS expected_column
UNION ALL
SELECT 'descomptes' AS expected_table, 'USOC_APPROVAL_REF' AS expected_column
UNION ALL
SELECT 'descomptes' AS expected_table, 'USOC_APPROVED_BY' AS expected_column
UNION ALL
SELECT 'inscripcions' AS expected_table, 'TIPUS_DOCUMENT' AS expected_column
UNION ALL
SELECT 'inscripcions' AS expected_table, 'PAIS_EMISSOR_DOCUMENT' AS expected_column
UNION ALL
SELECT 'web_sif_integration_outbox' AS expected_table, 'SOURCE_SNAPSHOT_JSON' AS expected_column
) AS expected
LEFT JOIN information_schema.COLUMNS AS actual
 ON actual.TABLE_SCHEMA=DATABASE() AND actual.TABLE_NAME=expected.expected_table
 AND actual.COLUMN_NAME=expected.expected_column
ORDER BY expected.expected_table, expected.expected_column;

-- DNI no es redueix: el DDL guardat manté amplades >=30, collation, default i comentari.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
       CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='DNI';

SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,CREATE_OPTIONS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
  'course_enrollment_attempt_journal',
  'course_enrollment_pricing_snapshot',
  'course_enrollment_stacked_coupon_snapshot',
  'course_enrollment_temporal_snapshot',
  'descomptes',
  'descomptes_grup',
  'discount_documentary_acceptance',
  'discount_documentary_projection',
  'fact_relation_maintenance_event',
  'group_enrollment_attempts',
  'idpag_sequence',
  'inscripcions',
  'sif_legacy_summary_history',
  'sif_legacy_summary_state',
  'uc002_payment_note_command',
  'uc002_payment_note_outbox',
  'uc020b_pending_enrollment_request',
  'uc020b_web_projection_receipt',
  'uc091_group_quote_snapshot',
  'uc107_confirmation_reissue_audit',
  'uc107_enrollment_receipt',
  'usoc_affiliate_enrollment_price_snapshot',
  'usoc_enrollment_contract_quote',
  'usoc_enrollment_quote_revocation',
  'usoc_secretary_denial_offer',
  'web_sif_integration_outbox')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME,ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,
       EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
  'course_enrollment_attempt_journal',
  'course_enrollment_pricing_snapshot',
  'course_enrollment_stacked_coupon_snapshot',
  'course_enrollment_temporal_snapshot',
  'descomptes',
  'descomptes_grup',
  'discount_documentary_acceptance',
  'discount_documentary_projection',
  'fact_relation_maintenance_event',
  'group_enrollment_attempts',
  'idpag_sequence',
  'inscripcions',
  'sif_legacy_summary_history',
  'sif_legacy_summary_state',
  'uc002_payment_note_command',
  'uc002_payment_note_outbox',
  'uc020b_pending_enrollment_request',
  'uc020b_web_projection_receipt',
  'uc091_group_quote_snapshot',
  'uc107_confirmation_reissue_audit',
  'uc107_enrollment_receipt',
  'usoc_affiliate_enrollment_price_snapshot',
  'usoc_enrollment_contract_quote',
  'usoc_enrollment_quote_revocation',
  'usoc_secretary_denial_offer',
  'web_sif_integration_outbox')
ORDER BY TABLE_NAME,ORDINAL_POSITION;

SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,
       INDEX_TYPE,IS_VISIBLE,EXPRESSION
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
  'course_enrollment_attempt_journal',
  'course_enrollment_pricing_snapshot',
  'course_enrollment_stacked_coupon_snapshot',
  'course_enrollment_temporal_snapshot',
  'descomptes',
  'descomptes_grup',
  'discount_documentary_acceptance',
  'discount_documentary_projection',
  'fact_relation_maintenance_event',
  'group_enrollment_attempts',
  'idpag_sequence',
  'inscripcions',
  'sif_legacy_summary_history',
  'sif_legacy_summary_state',
  'uc002_payment_note_command',
  'uc002_payment_note_outbox',
  'uc020b_pending_enrollment_request',
  'uc020b_web_projection_receipt',
  'uc091_group_quote_snapshot',
  'uc107_confirmation_reissue_audit',
  'uc107_enrollment_receipt',
  'usoc_affiliate_enrollment_price_snapshot',
  'usoc_enrollment_contract_quote',
  'usoc_enrollment_quote_revocation',
  'usoc_secretary_denial_offer',
  'web_sif_integration_outbox')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,
       IF(k.REFERENCED_TABLE_SCHEMA=DATABASE(),'$SELF',k.REFERENCED_TABLE_SCHEMA) AS referenced_schema,
       k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE AS k
JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r
 ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME
 AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME IN (
  'course_enrollment_attempt_journal',
  'course_enrollment_pricing_snapshot',
  'course_enrollment_stacked_coupon_snapshot',
  'course_enrollment_temporal_snapshot',
  'descomptes',
  'descomptes_grup',
  'discount_documentary_acceptance',
  'discount_documentary_projection',
  'fact_relation_maintenance_event',
  'group_enrollment_attempts',
  'idpag_sequence',
  'inscripcions',
  'sif_legacy_summary_history',
  'sif_legacy_summary_state',
  'uc002_payment_note_command',
  'uc002_payment_note_outbox',
  'uc020b_pending_enrollment_request',
  'uc020b_web_projection_receipt',
  'uc091_group_quote_snapshot',
  'uc107_confirmation_reissue_audit',
  'uc107_enrollment_receipt',
  'usoc_affiliate_enrollment_price_snapshot',
  'usoc_enrollment_contract_quote',
  'usoc_enrollment_quote_revocation',
  'usoc_secretary_denial_offer',
  'web_sif_integration_outbox')
ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION;

-- Inclou tots els CHECK per detectar també col·lisions de nom entre taules.
SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,c.CHECK_CLAUSE,t.ENFORCED
FROM information_schema.TABLE_CONSTRAINTS AS t
JOIN information_schema.CHECK_CONSTRAINTS AS c
 ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK'
ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME;

SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,
       ACTION_STATEMENT,SQL_MODE,CHARACTER_SET_CLIENT,COLLATION_CONNECTION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN (
  'course_enrollment_attempt_journal',
  'course_enrollment_pricing_snapshot',
  'course_enrollment_stacked_coupon_snapshot',
  'course_enrollment_temporal_snapshot',
  'descomptes',
  'descomptes_grup',
  'discount_documentary_acceptance',
  'discount_documentary_projection',
  'fact_relation_maintenance_event',
  'group_enrollment_attempts',
  'idpag_sequence',
  'inscripcions',
  'sif_legacy_summary_history',
  'sif_legacy_summary_state',
  'uc002_payment_note_command',
  'uc002_payment_note_outbox',
  'uc020b_pending_enrollment_request',
  'uc020b_web_projection_receipt',
  'uc091_group_quote_snapshot',
  'uc107_confirmation_reissue_audit',
  'uc107_enrollment_receipt',
  'usoc_affiliate_enrollment_price_snapshot',
  'usoc_enrollment_contract_quote',
  'usoc_enrollment_quote_revocation',
  'usoc_secretary_denial_offer',
  'web_sif_integration_outbox')
ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME;
