-- GESTIO DEV: SELECT-only observations of the existing admin/history metadata.
-- The historical filename describes 14 physical tables in the supplied snapshot:
-- 13 active tables and the retired, unrelated intranet. Preserve that table if
-- present; its absence does not require creating or migrating the retired system.
-- legacy_facts_rels_snapshot is optional UC011 staging. Presence is not approval
-- of its shape, source identities, data, or a fiscal import.
-- A target may already be populated or partially migrated. Never assume empty.
-- Metadata visibility and actual data need independent checks; counts here do
-- not certify schema readiness. No table selection, DDL or row changes occur.

WITH required_tables AS (
 SELECT 'aobservacions' AS name UNION ALL SELECT 'bestretes'
 UNION ALL SELECT 'calendaris' UNION ALL SELECT 'cobraments'
 UNION ALL SELECT 'dates_cobraments' UNION ALL SELECT 'estat'
 UNION ALL SELECT 'factures' UNION ALL SELECT 'informe_tutor'
 UNION ALL SELECT 'mailing_centres' UNION ALL SELECT 'mailing_trobades'
 UNION ALL SELECT 'mesos' UNION ALL SELECT 'revisio_tutor'
 UNION ALL SELECT 'suspesos'
)
SELECT 'gestio_dev' AS inspected_database,
 DATABASE() AS selected_database,VERSION() AS mysql_version,
 COUNT(t.TABLE_NAME) AS total_tables,
 (SELECT COUNT(*) FROM required_tables) AS target_business_tables,
 COALESCE(SUM(r.name IS NOT NULL),0) AS business_tables,
 COALESCE(SUM(t.TABLE_NAME='intranet'),0) AS retired_other_system_tables,
 COALESCE(SUM(t.TABLE_NAME='legacy_facts_rels_snapshot'),0) AS optional_staging_tables,
 COALESCE(SUM(t.ENGINE='InnoDB'),0) AS innodb_tables,
 COALESCE(SUM(t.ENGINE<>'InnoDB'),0) AS non_innodb,
 COALESCE(SUM(t.TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4
FROM information_schema.TABLES t
LEFT JOIN required_tables r ON r.name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='gestio_dev' AND t.TABLE_TYPE='BASE TABLE';

-- Report only missing active tables. Neither the retired table nor optional
-- staging is required. Review differences without creating or dropping here.
WITH required_tables AS (
 SELECT 'aobservacions' AS name UNION ALL SELECT 'bestretes'
 UNION ALL SELECT 'calendaris' UNION ALL SELECT 'cobraments'
 UNION ALL SELECT 'dates_cobraments' UNION ALL SELECT 'estat'
 UNION ALL SELECT 'factures' UNION ALL SELECT 'informe_tutor'
 UNION ALL SELECT 'mailing_centres' UNION ALL SELECT 'mailing_trobades'
 UNION ALL SELECT 'mesos' UNION ALL SELECT 'revisio_tutor'
 UNION ALL SELECT 'suspesos'
)
SELECT e.name AS missing_table
FROM required_tables e
LEFT JOIN information_schema.TABLES t
 ON t.TABLE_SCHEMA='gestio_dev' AND t.TABLE_NAME=e.name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL ORDER BY e.name;

-- Both optional objects are permitted when present, without treating them as
-- active migration targets or certifying their structure or use.
WITH allowed_tables AS (
 SELECT 'aobservacions' AS name UNION ALL SELECT 'bestretes'
 UNION ALL SELECT 'calendaris' UNION ALL SELECT 'cobraments'
 UNION ALL SELECT 'dates_cobraments' UNION ALL SELECT 'estat'
 UNION ALL SELECT 'factures' UNION ALL SELECT 'informe_tutor'
 UNION ALL SELECT 'mailing_centres' UNION ALL SELECT 'mailing_trobades'
 UNION ALL SELECT 'mesos' UNION ALL SELECT 'revisio_tutor'
 UNION ALL SELECT 'suspesos' UNION ALL SELECT 'intranet'
 UNION ALL SELECT 'legacy_facts_rels_snapshot'
)
SELECT t.TABLE_NAME AS unexpected_table
FROM information_schema.TABLES t
LEFT JOIN allowed_tables e ON e.name=t.TABLE_NAME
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
