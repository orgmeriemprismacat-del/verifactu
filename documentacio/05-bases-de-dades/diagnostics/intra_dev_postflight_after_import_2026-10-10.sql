-- PrisMa — POST-FLIGHT de intra_dev després d'importar schema-next.
-- EXCLUSIVAMENT SELECT. Esperem 15 taules InnoDB i els noms exactes.
USE `intra_dev`;
SELECT DATABASE() AS selected_database,@@version AS mysql_version;
SELECT COUNT(*) AS actual_tables, 15 AS expected_tables,
       COALESCE(SUM(ENGINE='InnoDB'),0) AS innodb_tables,
       COALESCE(SUM(ENGINE<>'InnoDB'),0) AS non_innodb_tables,
       COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4_default_collations,
       CASE WHEN COUNT(*)=15
                   AND COALESCE(SUM(ENGINE='InnoDB'),0)=15
                   AND COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0)=0
            THEN 'TABLE_ENGINE_COLLATION_PASS' ELSE 'STOP_OR_REVIEW' END AS result
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE';

-- Esperem CAP resultat: totes les taules del manifest existeixen.
WITH expected AS (
SELECT 'apartats' AS table_name
UNION ALL SELECT 'codis_errors_intranet'
UNION ALL SELECT 'entitats'
UNION ALL SELECT 'entitats_resp'
UNION ALL SELECT 'funcionalitats'
UNION ALL SELECT 'motiu_canvi'
UNION ALL SELECT 'params'
UNION ALL SELECT 'pendents'
UNION ALL SELECT 'rols'
UNION ALL SELECT 'usuaris'
UNION ALL SELECT 'xarxes_dates'
UNION ALL SELECT 'intra_user_role'
UNION ALL SELECT 'intra_role_permission'
UNION ALL SELECT 'intra_sif_action_journal'
UNION ALL SELECT 'intra_apartat_permission'
)
SELECT e.table_name AS missing_table
FROM expected e
LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA='intra_dev'
 AND t.TABLE_NAME=e.table_name AND t.TABLE_TYPE='BASE TABLE'
WHERE t.TABLE_NAME IS NULL
ORDER BY e.table_name;

-- Esperem CAP resultat: cap taula extra aliena al manifest.
WITH expected AS (
SELECT 'apartats' AS table_name
UNION ALL SELECT 'codis_errors_intranet'
UNION ALL SELECT 'entitats'
UNION ALL SELECT 'entitats_resp'
UNION ALL SELECT 'funcionalitats'
UNION ALL SELECT 'motiu_canvi'
UNION ALL SELECT 'params'
UNION ALL SELECT 'pendents'
UNION ALL SELECT 'rols'
UNION ALL SELECT 'usuaris'
UNION ALL SELECT 'xarxes_dates'
UNION ALL SELECT 'intra_user_role'
UNION ALL SELECT 'intra_role_permission'
UNION ALL SELECT 'intra_sif_action_journal'
UNION ALL SELECT 'intra_apartat_permission'
)
SELECT t.TABLE_NAME AS unexpected_table
FROM information_schema.TABLES t
LEFT JOIN expected e ON e.table_name=t.TABLE_NAME
WHERE t.TABLE_SCHEMA='intra_dev' AND t.TABLE_TYPE='BASE TABLE'
 AND e.table_name IS NULL
ORDER BY t.TABLE_NAME;

-- Inspecció addicional de les taules pròpies de les integracions.

SELECT COUNT(*) AS user_role_rows FROM intra_user_role;
SELECT COUNT(*) AS role_permission_rows FROM intra_role_permission;
SELECT COUNT(*) AS sif_actions_rows FROM intra_sif_action_journal;
SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,
       REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA='intra_dev' AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;

-- Esperem 3 CHECK explícits del model amb intra_apartat_permission.
SELECT COUNT(*) AS declared_check_count, 3 AS expected_check_count
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev' AND CONSTRAINT_TYPE='CHECK';

-- Esperem 7 FK explícites entre les noves taules INTRANET i les legacy.
SELECT COUNT(DISTINCT CONSTRAINT_NAME) AS declared_fk_count,
       7 AS expected_fk_count
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev' AND CONSTRAINT_TYPE='FOREIGN KEY'
 AND TABLE_NAME IN ('intra_user_role','intra_role_permission','intra_sif_action_journal',
    'intra_apartat_permission');

-- Confirmació de la millora additiva d'índexs per les consultes legacy.
SELECT TABLE_NAME, INDEX_NAME,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS index_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev' AND INDEX_NAME IN (
 'idx_intra_apartats_menu','idx_intra_apartats_url',
 'idx_intra_params_key_window','idx_intra_params_type_window',
 'idx_intra_ent_resp_window','idx_intra_entitats_rao',
 'idx_intra_pendents_oberts','idx_intra_pendents_fets',
 'idx_intra_pendents_usuari','idx_intra_xarxes_data')
GROUP BY TABLE_NAME,INDEX_NAME ORDER BY TABLE_NAME,INDEX_NAME;

-- IMPORTANT: aquí es comprova ESTRUCTURA, no funcionament PHP/E2E.
-- No s'ha importat cap fixture ni credencial de prova per aquest paquet.

-- Motiu de canvi: 6 columnes d'auditoria opcionals i un UUID SIF únic.
SELECT
  COUNT(*) AS present_trace_columns, 6 AS expected_trace_columns,
  CASE WHEN COUNT(*)=6 THEN 'REASON_COLUMNS_PASS' ELSE 'REVIEW_REASON_COLUMNS' END AS result
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
 AND COLUMN_NAME IN
 ('SIF_UUID_EVENT','ID_INSC_DESTI','ACTOR_ID','CORRELATION_ID',
  'REASON_CODE','OCCURRED_AT');

SELECT INDEX_NAME,NON_UNIQUE,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
 AND INDEX_NAME IN
 ('idx_motiu_canvi_insc','uq_motiu_canvi_sif_event',
  'idx_motiu_canvi_insc_occurred')
GROUP BY INDEX_NAME,NON_UNIQUE ORDER BY INDEX_NAME;
