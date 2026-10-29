-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_29_000001_reconcile_existing_dashboard_checks.sql
-- Canonical SHA256: ef299382e3e851b58a48955726733a5b238a6bb10732db070afa060c075ac97d
-- Review group: 59_additive_sources

-- Additive reconciliation for pre-existing SIF dashboard tables (28/10 DEV dump).
-- The original 2026_10_11_000001 migration already defines these eight CHECKs.
-- MySQL8 InnoDB only. No DELETE/UPDATE, no invoice/payment/fiscal actions.
-- Run only through the CANONICAL MigrationRunner after preflight and backup.
-- If the source data violates a CHECK, ALTER fails; never silently sanitize rows.
-- Applied check names are preserved; collision with a different constraint type fails.
-- The existence test avoids re-adding a correctly named CHECK in fresh environments.

-- sif_panel_notification.chk_sif_panel_notification_severity
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_panel_notification'
 AND CONSTRAINT_NAME='chk_sif_panel_notification_severity' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_panel_notification ADD CONSTRAINT chk_sif_panel_notification_severity CHECK (SEVERITY IN (''INFO'',''LOW'',''MEDIUM'',''HIGH'',''CRITICAL''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_panel_notification.chk_sif_panel_notification_status
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_panel_notification'
 AND CONSTRAINT_NAME='chk_sif_panel_notification_status' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_panel_notification ADD CONSTRAINT chk_sif_panel_notification_status CHECK (STATUS IN (''ACTIVE'',''RESOLVED'',''WITHDRAWN''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_panel_notification_target.chk_sif_panel_target_channel
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_panel_notification_target'
 AND CONSTRAINT_NAME='chk_sif_panel_target_channel' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_panel_notification_target ADD CONSTRAINT chk_sif_panel_target_channel CHECK (CHANNEL IN (''SIF_PANEL'',''INTRANET''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_panel_notification_target.chk_sif_panel_target_type
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_panel_notification_target'
 AND CONSTRAINT_NAME='chk_sif_panel_target_type' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_panel_notification_target ADD CONSTRAINT chk_sif_panel_target_type CHECK (TARGET_TYPE IN (''USER'',''ROLE'',''ALL''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_panel_notification_target.chk_sif_panel_target_all
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_panel_notification_target'
 AND CONSTRAINT_NAME='chk_sif_panel_target_all' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_panel_notification_target ADD CONSTRAINT chk_sif_panel_target_all CHECK (TARGET_TYPE <> ''ALL'' OR TARGET_KEY = ''*'')','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_panel_notification_user_state.chk_sif_panel_user_state_channel
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_panel_notification_user_state'
 AND CONSTRAINT_NAME='chk_sif_panel_user_state_channel' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_panel_notification_user_state ADD CONSTRAINT chk_sif_panel_user_state_channel CHECK (CHANNEL IN (''SIF_PANEL'',''INTRANET''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_dashboard_alert_rule.chk_sif_dashboard_alert_operator
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_dashboard_alert_rule'
 AND CONSTRAINT_NAME='chk_sif_dashboard_alert_operator' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_dashboard_alert_rule ADD CONSTRAINT chk_sif_dashboard_alert_operator CHECK (COMPARISON_OPERATOR IN (''>'',''>='',''<'',''<='',''='',''!=''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- sif_dashboard_alert_rule.chk_sif_dashboard_alert_severity
SET @add_if_missing := (
 SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_dashboard_alert_rule'
 AND CONSTRAINT_NAME='chk_sif_dashboard_alert_severity' AND CONSTRAINT_TYPE='CHECK'
);
SET @ddl := IF(@add_if_missing=0,'ALTER TABLE sif_dashboard_alert_rule ADD CONSTRAINT chk_sif_dashboard_alert_severity CHECK (SEVERITY IN (''INFO'',''LOW'',''MEDIUM'',''HIGH'',''CRITICAL''))','SELECT 1');
PREPARE sif_panel_chk FROM @ddl;
EXECUTE sif_panel_chk;
DEALLOCATE PREPARE sif_panel_chk;

-- Audit exactly eight canonical CHECK names; this query is diagnostic only.
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK' AND TABLE_NAME IN
('sif_panel_notification','sif_panel_notification_target','sif_panel_notification_user_state','sif_dashboard_alert_rule')
ORDER BY TABLE_NAME,CONSTRAINT_NAME;
