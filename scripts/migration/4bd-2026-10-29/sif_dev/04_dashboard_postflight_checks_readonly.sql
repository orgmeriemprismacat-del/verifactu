-- SIF DEV postflight of eight explicit dashboard CHECKs, READ ONLY.
-- Does not validate backfill of legacy invoices, AEAT, bank, PDF, or SMTP.
SELECT DATABASE() AS connected_database, VERSION() AS mysql_version;
WITH needed AS (
  SELECT 'sif_panel_notification' AS tbl,'chk_sif_panel_notification_severity' AS cn
  UNION ALL SELECT 'sif_panel_notification','chk_sif_panel_notification_status'
  UNION ALL SELECT 'sif_panel_notification_target','chk_sif_panel_target_channel'
  UNION ALL SELECT 'sif_panel_notification_target','chk_sif_panel_target_type'
  UNION ALL SELECT 'sif_panel_notification_target','chk_sif_panel_target_all'
  UNION ALL SELECT 'sif_panel_notification_user_state','chk_sif_panel_user_state_channel'
  UNION ALL SELECT 'sif_dashboard_alert_rule','chk_sif_dashboard_alert_operator'
  UNION ALL SELECT 'sif_dashboard_alert_rule','chk_sif_dashboard_alert_severity'
)
SELECT n.tbl, n.cn, CASE WHEN tc.CONSTRAINT_NAME IS NOT NULL THEN 'PRESENT' ELSE 'MISSING' END AS status,
       cc.CHECK_CLAUSE
FROM needed n
LEFT JOIN information_schema.TABLE_CONSTRAINTS tc
 ON tc.TABLE_SCHEMA='sif_dev' AND tc.TABLE_NAME=n.tbl
 AND tc.CONSTRAINT_NAME=n.cn AND tc.CONSTRAINT_TYPE='CHECK'
LEFT JOIN information_schema.CHECK_CONSTRAINTS cc
 ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
ORDER BY n.tbl,n.cn;
-- Inspect exact clauses against canonical 2026_10_11_000001 + 2026_10_29_000001 SQL.
SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_dev.sif_schema_migration
WHERE MIGRATION_FILE IN (
 '2026_10_11_000001_add_sif_panel_dashboard.sql',
 '2026_10_29_000001_reconcile_existing_dashboard_checks.sql'
);
