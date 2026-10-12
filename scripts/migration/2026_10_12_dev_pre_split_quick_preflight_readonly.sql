-- WEB / GESTIO / SIF / INTRA: PHPMyAdmin quick preflight (READ ONLY)
-- Date: 2026-10-12. Run with a restricted account; no USE, DDL or DML.
-- Read only metadata from information_schema. No personal row content.
-- A good count is NOT release approval or proof of data/financial integrity.
SELECT DATABASE() AS selected_database, VERSION() AS mysql_version,
       CURRENT_USER() AS connected_principal;

WITH targets AS (
    SELECT 'web_dev' AS db_name, 66 AS business_target, 'WEB_DEV' AS purpose
    UNION ALL SELECT 'web_pre', 66, 'WEB_PRE'
    UNION ALL SELECT 'gestio_dev', 14, 'ADMIN_AND_LEGACY_INVOICE_DEV'
), inventory AS (
    SELECT t.db_name, t.business_target, t.purpose,
           s.SCHEMA_NAME IS NOT NULL AS schema_exists,
           COUNT(x.TABLE_NAME) AS physical_tables,
           COALESCE(SUM(x.TABLE_NAME = 'legacy_facts_rels_snapshot'),0) AS staging_tables,
           COALESCE(SUM(x.TABLE_NAME <> 'legacy_facts_rels_snapshot'),0) AS business_tables,
           COALESCE(SUM(x.ENGINE <> 'InnoDB'),0) AS non_innodb,
           COALESCE(SUM(x.TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4
    FROM targets t
    LEFT JOIN information_schema.SCHEMATA s ON s.SCHEMA_NAME = t.db_name
    LEFT JOIN information_schema.TABLES x
      ON x.TABLE_SCHEMA = t.db_name AND x.TABLE_TYPE='BASE TABLE'
    GROUP BY t.db_name,t.business_target,t.purpose,s.SCHEMA_NAME
)
SELECT purpose, db_name, schema_exists, physical_tables, staging_tables,
       business_tables, business_target, non_innodb, non_utf8mb4,
       CASE
         WHEN schema_exists=0 THEN 'STOP_DATABASE_ABSENT'
         WHEN purpose='ADMIN_AND_LEGACY_INVOICE_DEV'
              AND staging_tables NOT IN (0,1) THEN 'STOP_STAGING_DRIFT'
         WHEN business_tables <> business_target THEN 'STOP_COUNT_DRIFT'
         WHEN purpose <> 'ADMIN_AND_LEGACY_INVOICE_DEV' AND staging_tables <> 0
              THEN 'STOP_UNEXPECTED_STAGING'
         WHEN non_innodb <> 0 OR non_utf8mb4 <> 0 THEN 'REVIEW_STORAGE_OR_COLLATION'
         ELSE 'COUNT_ONLY_MATCHES_REQUIRES_DETAILED_POSTFLIGHT'
       END AS result
FROM inventory ORDER BY db_name;

-- SIF DEV IS ALREADY INITIALIZED: NEVER RUN EMPTY BOOTSTRAP ON IT.
-- Counts below deliberately have NO hard-coded expected number.
SELECT s.SCHEMA_NAME AS db_name,
       COUNT(t.TABLE_NAME) AS existing_business_tables,
       COALESCE(SUM(t.TABLE_NAME='sif_schema_migration'),0) AS migration_ledger_exists,
       COALESCE(SUM(t.TABLE_NAME='factura'),0) AS fiscal_invoice_table_exists,
       COALESCE(SUM(t.TABLE_NAME='fact_rels'),0) AS fiscal_relation_table_exists
FROM information_schema.SCHEMATA s
LEFT JOIN information_schema.TABLES t
  ON t.TABLE_SCHEMA=s.SCHEMA_NAME AND t.TABLE_TYPE='BASE TABLE'
WHERE s.SCHEMA_NAME IN ('sif_dev','sif_test','sif_pre','factures')
GROUP BY s.SCHEMA_NAME ORDER BY s.SCHEMA_NAME;

-- A missing entry is not proof the database should be initialized.
-- In WEB, the 9-field bridge is only a group -> issued SIF UUID projection.
-- Never use group membership alone to grant invoice access to a student.
WITH fields AS (
  SELECT name FROM JSON_TABLE(
    '["ID","FACTURA_RELACIONADA","SIF_UUID_FACTURA","TIPUS_DOCUMENT","FORMA_PAGAMENT","SYNC_STATE","IDEMPOTENCY_KEY","CREATED_AT","UPDATED_AT"]',
    '$[*]' COLUMNS(name VARCHAR(64) PATH '$')
  ) j
), envs AS (
  SELECT 'web_dev' AS db_name UNION ALL SELECT 'web_pre'
)
SELECT envs.db_name, fields.name AS missing_bridge_column
FROM envs CROSS JOIN fields
LEFT JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA=envs.db_name
 AND c.TABLE_NAME='fact_rels' AND c.COLUMN_NAME=fields.name
WHERE c.COLUMN_NAME IS NULL ORDER BY envs.db_name,fields.name;

-- Exactly these legacy tables must not be restored to either new WEB schema.
SELECT TABLE_SCHEMA,TABLE_NAME AS forbidden_web_legacy_table
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','web_pre') AND TABLE_TYPE='BASE TABLE'
 AND TABLE_NAME IN ('factures','facts_rels','estat','model_calendaris')
ORDER BY TABLE_SCHEMA,TABLE_NAME;

-- Stop here. For detail, run the per-schema 66/14 postflights, the SIF ledger
-- inventory and approved data-specific diagnostics. Never import anything on
-- the basis of these counts alone.
