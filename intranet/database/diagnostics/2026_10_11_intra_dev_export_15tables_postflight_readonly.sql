-- PrisMa intra_dev / postflight del dump d'estructura exportat 11/10/2026 01:13.
-- NOMES LECTURA; MySQL 8.0.40; no executa DDL/DML.
-- El dump compartit: 15 CREATE TABLE, 7 FK, 10 index de consulta, 0 CHECK.
USE `intra_dev`;

-- 1. Estat, motors i collations reals.
SELECT DATABASE() AS database_name, VERSION() AS mysql_version,
       COUNT(*) AS tables_present, 15 AS tables_expected,
       COALESCE(SUM(ENGINE <> 'InnoDB'),0) AS tables_not_innodb,
       COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS tables_not_utf8mb4
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE';

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;

-- 2. Restriccions CHECK: la baseline requereix exactament 3.
SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS tc
JOIN information_schema.CHECK_CONSTRAINTS cc
  ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA
 AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
WHERE tc.TABLE_SCHEMA='intra_dev'
  AND tc.CONSTRAINT_TYPE='CHECK'
  AND tc.TABLE_NAME IN
    ('intra_role_permission','intra_sif_action_journal','intra_apartat_permission')
ORDER BY tc.TABLE_NAME,tc.CONSTRAINT_NAME;

WITH expected AS (
 SELECT 'intra_role_permission' AS table_name, 'chk_intra_permission' AS constraint_name
 UNION ALL SELECT 'intra_sif_action_journal','chk_intra_sif_action_status'
 UNION ALL SELECT 'intra_apartat_permission','chk_intra_apartat_permission'
)
SELECT e.table_name, e.constraint_name AS missing_check_name
FROM expected e
LEFT JOIN information_schema.TABLE_CONSTRAINTS tc
 ON tc.TABLE_SCHEMA='intra_dev'
 AND tc.TABLE_NAME=e.table_name
 AND tc.CONSTRAINT_NAME=e.constraint_name
 AND tc.CONSTRAINT_TYPE='CHECK'
WHERE tc.CONSTRAINT_NAME IS NULL
ORDER BY e.table_name;

-- 3. Dades incompatibles amb els CHECK previstos; tots 0 abans d'afegir-los.
SELECT 'intra_role_permission' AS table_name, COUNT(*) AS invalid_rows
FROM intra_role_permission
WHERE PERMISSION NOT IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN')
UNION ALL
SELECT 'intra_apartat_permission',COUNT(*)
FROM intra_apartat_permission
WHERE PERMISSION NOT IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN')
UNION ALL
SELECT 'intra_sif_action_journal',COUNT(*)
FROM intra_sif_action_journal
WHERE STATUS NOT IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED');

-- 4. FK reals (7 esperades).
SELECT COUNT(*) AS fk_actual,7 AS fk_expected
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
  AND CONSTRAINT_TYPE='FOREIGN KEY'
  AND TABLE_NAME IN
     ('intra_user_role','intra_role_permission',
      'intra_sif_action_journal','intra_apartat_permission');

-- 5. Indexos de consulta (10 esperats); nomes manifest, no indexos duplicats addicionals.
SELECT INDEX_NAME,
  GROUP_CONCAT(DISTINCT TABLE_NAME ORDER BY TABLE_NAME) AS table_name,
  GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columns_in_index
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev' AND INDEX_NAME IN
  ('idx_intra_apartats_menu','idx_intra_apartats_url',
   'idx_intra_params_key_window','idx_intra_params_type_window',
   'idx_intra_ent_resp_window','idx_intra_entitats_rao',
   'idx_intra_pendents_oberts','idx_intra_pendents_fets',
   'idx_intra_pendents_usuari','idx_intra_xarxes_data')
GROUP BY INDEX_NAME ORDER BY INDEX_NAME;

-- 6. UUID + traça: 6 columnes i clau unica esperats.
SELECT COUNT(*) AS trace_columns_actual,6 AS trace_columns_expected
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
AND COLUMN_NAME IN
 ('SIF_UUID_EVENT','ID_INSC_DESTI','ACTOR_ID','CORRELATION_ID',
  'REASON_CODE','OCCURRED_AT');

SELECT INDEX_NAME, NON_UNIQUE,
 GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
GROUP BY INDEX_NAME,NON_UNIQUE ORDER BY INDEX_NAME;

-- 7. Diferencies ja detectades en l'export: collation per defecte de
-- motiu_canvi, pendents i xarxes_dates = utf8mb4_0900_ai_ci.
-- Valid, pero la baseline GitHub diu utf8mb4_unicode_ci. No fer CONVERT a cegues:
-- SIF_UUID_EVENT exigeix ascii_bin i altres columnes mantenen collation propia.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev'
 AND TABLE_NAME IN ('motiu_canvi','pendents','xarxes_dates')
 AND COLLATION_NAME IS NOT NULL
ORDER BY TABLE_NAME,ORDINAL_POSITION;
