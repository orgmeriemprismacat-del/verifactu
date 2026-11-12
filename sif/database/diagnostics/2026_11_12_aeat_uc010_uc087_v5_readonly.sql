-- PAY-DEV / sif_dev V5 targeted follow-up to V4 (2026-11-12T18:48:06Z).
-- SELECT-ONLY; copy to phpMyAdmin SQL tab with sif_dev selected.
-- Not a migration, not a permissions grant, not a trigger installer.
-- No invoice, fiscal hash, customer identity value or secret is selected.
-- All results only confirm current observation/visibility, not historical execution.

-- 1. Confirm actual connected MySQL principal and trigger visibility.
-- CURRENT_USER() is the effective MySQL account, not a proof of TRIGGER rights.
-- If this is not the account expected to have trigger visibility, also check
-- SHOW GRANTS FOR CURRENT_USER() manually using read-only administration.
SELECT 'SIF_DEV_V5_READ_ONLY' AS diagnostic,
       DATABASE() AS selected_schema,
       IF(DATABASE()='sif_dev','TARGET_OK','WRONG_SCHEMA_STOP') AS guard_status,
       CURRENT_USER() AS effective_mysql_account,
       USER() AS login_mysql_account,
       VERSION() AS mysql_version,
       @@GLOBAL.log_bin AS global_log_bin,
       @@GLOBAL.log_bin_trust_function_creators AS global_trust_function_creators,
       (SELECT COUNT(*)
          FROM information_schema.TRIGGERS t
         WHERE t.TRIGGER_SCHEMA=DATABASE()) AS total_triggers_visible_in_schema,
       (SELECT COUNT(*)
          FROM information_schema.TRIGGERS t
         WHERE t.TRIGGER_SCHEMA=DATABASE()
           AND t.TRIGGER_NAME IN (
            'trg_operational_event_uc010_no_delete',
            'trg_operational_event_uc010_no_update',
            'trg_sif_audit_event_uc010_no_delete',
            'trg_sif_audit_event_uc010_no_update',
            'trg_sif_declaration_no_delete',
            'trg_sif_declaration_no_update',
            'trg_sif_declaration_validate_insert',
            'trg_sif_version_activation_no_delete',
            'trg_sif_version_activation_no_update',
            'trg_sif_version_activation_validate_chain',
            'trg_sif_version_activation_validate_insert',
            'trg_sif_version_no_delete',
            'trg_sif_version_state_no_delete',
            'trg_sif_version_state_validate_pointer',
            'trg_sif_version_validate_insert',
            'trg_sif_version_validate_update'
           )) AS uc010_triggers_visible,
       UTC_TIMESTAMP(6) AS observed_at_utc
 WHERE DATABASE()='sif_dev';

-- 2. Exact field metadata required by two capacity migrations.
-- Does not read NIF_CIF or ACTION_CODE values.
SELECT c.TABLE_NAME,c.COLUMN_NAME,c.COLUMN_TYPE,c.DATA_TYPE,
       c.CHARACTER_MAXIMUM_LENGTH,c.IS_NULLABLE,c.CHARACTER_SET_NAME,
       c.COLLATION_NAME,c.COLUMN_DEFAULT,c.COLUMN_COMMENT,c.EXTRA,
       t.ENGINE AS table_engine,
       @@SESSION.sql_mode AS session_sql_mode,
       CASE
         WHEN c.TABLE_NAME='commercial_operation_party' AND c.COLUMN_NAME='NIF_CIF'
              AND c.DATA_TYPE='varchar' AND c.CHARACTER_MAXIMUM_LENGTH>=30
              THEN 'UC087_WIDTH_SATISFIED_METADATA_ONLY'
         WHEN c.TABLE_NAME='commercial_operation_party' AND c.COLUMN_NAME='NIF_CIF'
              AND t.ENGINE='InnoDB' AND c.DATA_TYPE='varchar'
              AND c.CHARACTER_MAXIMUM_LENGTH BETWEEN 1 AND 29
              AND c.IS_NULLABLE='YES' AND c.EXTRA=''
              AND c.CHARACTER_SET_NAME REGEXP '^[A-Za-z0-9_]+$'
              AND c.COLLATION_NAME REGEXP '^[A-Za-z0-9_]+$'
              AND FIND_IN_SET('NO_BACKSLASH_ESCAPES',@@SESSION.sql_mode)=0
              THEN 'UC087_METADATA_COMPATIBLE_NOT_DDL_AUTHORIZATION'
         WHEN c.TABLE_NAME='commercial_operation_party' AND c.COLUMN_NAME='NIF_CIF'
              THEN 'UC087_MANUAL_SCHEMA_REVIEW'
         WHEN c.TABLE_NAME='uc090_postpayment_reviewer_grant' AND c.COLUMN_NAME='ACTION_CODE'
              AND c.DATA_TYPE='varchar' AND c.CHARACTER_MAXIMUM_LENGTH>=40
              THEN 'UC090_WIDTH_SATISFIED_METADATA_ONLY'
         WHEN c.TABLE_NAME='uc090_postpayment_reviewer_grant' AND c.COLUMN_NAME='ACTION_CODE'
              THEN 'UC090_MANUAL_SCHEMA_REVIEW'
         ELSE 'UNEXPECTED_COLUMN' END AS width_screening
  FROM information_schema.COLUMNS c
  JOIN information_schema.TABLES t
    ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
 WHERE c.TABLE_SCHEMA=DATABASE() AND DATABASE()='sif_dev'
   AND (
     (c.TABLE_NAME='commercial_operation_party' AND c.COLUMN_NAME='NIF_CIF')
     OR (c.TABLE_NAME='uc090_postpayment_reviewer_grant' AND c.COLUMN_NAME='ACTION_CODE')
   )
 ORDER BY c.TABLE_NAME,c.COLUMN_NAME;

-- 3. UC087 aggregate data safety check. No personal identifier values exported.
-- A widening from 20 to >=30 must still be approved after full reconciliation.
SELECT COUNT(*) AS participant_rows,
       COUNT(NIF_CIF) AS populated_nif_cif_rows,
       COALESCE(MAX(CHAR_LENGTH(NIF_CIF)),0) AS longest_existing_nif_cif_chars,
       SUM(CASE WHEN CHAR_LENGTH(NIF_CIF)>20 THEN 1 ELSE 0 END) AS over_20_chars,
       'COUNTS_ONLY_NO_PERSONAL_DATA' AS evidence_scope
  FROM commercial_operation_party
 WHERE DATABASE()='sif_dev';

-- 4. UC010 and seed canonical preconditions rechecked as counts, without DDL.
SELECT (SELECT COUNT(*) FROM sif_schema_migration) AS migration_ledger_rows,
       (SELECT COUNT(*) FROM sif_seed_migration) AS seed_ledger_rows,
       (SELECT COUNT(*) FROM sif_version) AS sif_version_rows,
       (SELECT COUNT(*) FROM sif_declaration) AS sif_declaration_rows,
       (SELECT COUNT(*) FROM sif_version_activation) AS sif_version_activation_rows,
       (SELECT COUNT(*) FROM sif_version_state) AS singleton_state_rows,
       (SELECT COUNT(*) FROM sif_version_state
         WHERE ID=1 AND LOCK_VERSION=0 AND ACTIVE_UUID_VERSION IS NULL) AS initial_singleton_rows,
       'NO_LEDGER_REPAIR_OR_SEED_EXECUTION_PERFORMED' AS evidence_scope
 WHERE DATABASE()='sif_dev';
