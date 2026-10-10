-- PrisMa / VERI*FACTU. Audit of PHYSICAL SCHEMA NAMES, NOT DATA.
-- MySQL 8 / phpMyAdmin. ALL statements are SELECT/metadata reads.
-- Read-only. Execute with a user allowed to inspect information_schema.
-- A not-visible schema may be absent OR hidden by the current user's permissions.
-- NEVER paste credentials, personal rows or financial data into evidence.

SELECT DATABASE() AS active_schema,
       CURRENT_USER() AS authenticated_sql_account,
       VERSION() AS mysql_version,
       CURRENT_TIMESTAMP() AS checked_at;

WITH expected AS (
    SELECT 'PAY' AS system_name, 'DEV' AS stage, 'sif_dev' AS db_name UNION ALL
    SELECT 'PAY', 'TEST', 'sif_test' UNION ALL
    SELECT 'PAY', 'PRE', 'sif_pre' UNION ALL
    SELECT 'PAY', 'PROD', 'factures' UNION ALL
    SELECT 'WEB', 'DEV', 'web_dev' UNION ALL
    SELECT 'WEB', 'PRE', 'web_pre' UNION ALL
    SELECT 'WEB', 'PROD', 'gestio' UNION ALL
    SELECT 'INTRANET', 'DEV', 'intra_dev' UNION ALL
    SELECT 'INTRANET', 'PRE', 'intra_pre' UNION ALL
    SELECT 'INTRANET', 'PROD', 'intranet_prisma'
)
SELECT e.system_name, e.stage, e.db_name,
       CASE WHEN s.SCHEMA_NAME IS NULL
            THEN 'NOT_VISIBLE_OR_MISSING' ELSE 'VISIBLE' END AS visibility_state,
       COUNT(t.TABLE_NAME) AS visible_base_tables
FROM expected AS e
LEFT JOIN information_schema.SCHEMATA AS s
  ON s.SCHEMA_NAME = e.db_name
LEFT JOIN information_schema.TABLES AS t
  ON t.TABLE_SCHEMA = e.db_name AND t.TABLE_TYPE = 'BASE TABLE'
GROUP BY e.system_name, e.stage, e.db_name, s.SCHEMA_NAME
ORDER BY FIELD(e.system_name, 'PAY', 'WEB', 'INTRANET'),
         FIELD(e.stage, 'DEV', 'TEST', 'PRE', 'PROD');

-- IMPORTANT: execute the following sections after selecting ONE actual DB in phpMyAdmin.
-- An empty DATABASE() means no DB selected: select the correct DB, then rerun.
SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE,
       IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_KEY
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX,
       COLUMN_NAME, INDEX_TYPE, SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, CONSTRAINT_NAME;

SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME,
       REFERENCED_COLUMN_NAME, ORDINAL_POSITION
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;

-- WEB business hints; only metadata is inspected. In an INTRANET or PAY DB
-- these rows can legitimately be absent. This is NOT a DDL prescription.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
 AND (
      (TABLE_NAME = 'inscripcions'
         AND COLUMN_NAME IN ('IDPAG','FACTURA_RELACIONADA','A_PAGAR','PAGAMENT'))
      OR (TABLE_NAME = 'factures' AND COLUMN_NAME = 'NUM_COMANDA')
      OR (TABLE_NAME = 'apartats'
         AND COLUMN_NAME IN ('ID','NOM','ROLS_VISUALITZAR','URL'))
 )
ORDER BY TABLE_NAME, ORDINAL_POSITION;
