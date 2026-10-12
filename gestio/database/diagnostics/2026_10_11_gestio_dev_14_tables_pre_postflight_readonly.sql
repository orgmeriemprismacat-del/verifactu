-- GESTIO DEV: READ-ONLY preflight / postflight for the 14-table admin+history schema
-- Never creates/drops/changes tables. User already created database gestio_dev.
USE `gestio_dev`;

SELECT DATABASE() AS selected_database,VERSION() AS mysql_version,
 COUNT(*) AS total_tables,14 AS target_business_tables,
 COALESCE(SUM(TABLE_NAME <> 'legacy_facts_rels_snapshot'),0) AS business_tables,
 COALESCE(SUM(TABLE_NAME = 'legacy_facts_rels_snapshot'),0) AS approved_staging_tables,
 COALESCE(SUM(ENGINE='InnoDB'),0) AS innodb_tables,
 COALESCE(SUM(ENGINE<>'InnoDB'),0) AS non_innodb,
 COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_TYPE='BASE TABLE';

-- BEFORE import: first SELECT must show total_tables=0. In that case
-- the missing_table result intentionally lists all 14 required tables.
-- AFTER import: expect business_tables=14, total_tables=14 or 15.
-- A 15th table is permitted ONLY if it is legacy_facts_rels_snapshot
-- intentionally created in DEV for UC-011. Do not DROP any unexpected table.
-- Expect zero missing_table / unexpected_table.
WITH expected AS (
 SELECT name FROM JSON_TABLE(
  '["aobservacions","bestretes","calendaris","cobraments","dates_cobraments","estat","factures","informe_tutor","intranet","legacy_facts_rels_snapshot","mailing_centres","mailing_trobades","mesos","revisio_tutor","suspesos"]', '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
 ) AS j
)
SELECT e.name AS missing_table
FROM expected e
LEFT JOIN information_schema.TABLES t
 ON t.TABLE_SCHEMA='gestio_dev' AND t.TABLE_NAME=e.name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL ORDER BY e.name;

WITH expected AS (
 SELECT name FROM JSON_TABLE(
  '["aobservacions","bestretes","calendaris","cobraments","dates_cobraments","estat","factures","informe_tutor","intranet","mailing_centres","mailing_trobades","mesos","revisio_tutor","suspesos"]', '$[*]' COLUMNS(name VARCHAR(128) PATH '$')
 ) AS j
)
SELECT t.TABLE_NAME AS unexpected_table
FROM information_schema.TABLES t
LEFT JOIN expected e ON e.name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='gestio_dev' AND t.TABLE_TYPE='BASE TABLE'
 AND e.name IS NULL ORDER BY t.TABLE_NAME;

-- The historical invoice table must be present POST-install,
-- while neither new fiscal relation table nor old linkage table is required.
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='gestio_dev'
AND TABLE_NAME IN ('factures','facts_rels','fact_rels','mailing','estat','model_calendaris')
ORDER BY TABLE_NAME;

-- Historical invoice display and linking columns.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='factures'
 AND COLUMN_NAME IN ('id','factura_relacionada','any','ordre','num','data','import','cif','num_comanda')
ORDER BY COLUMN_NAME;

-- 'estat' supports collaborator status history in gestio_dev, not web_dev.
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='estat'
 AND COLUMN_NAME IN ('ID','DNI','SITUACIO','DATA','observacions')
ORDER BY COLUMN_NAME;

-- Relevant PK/index metadata; actual business history needs an independent ETL.
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='gestio_dev'
AND TABLE_NAME IN ('factures','aobservacions','cobraments')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;
