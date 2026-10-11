-- PrisMa UC-071 - diagnosticar una intra_dev amb 13 taules.
-- NOMÉS LECTURA / MySQL 8.0.40: no canvia dades ni estructura.
-- Seleccionar NOMÉS la BD intra_dev. Comparar noms, PKs i índexs, no fer inferències per recompte.
USE `intra_dev`;

-- A: cada taula que FALTA respecte al manifest greenfield vigent (15 taules).
WITH expected AS (
    SELECT 'apartats' AS table_name UNION ALL
    SELECT 'codis_errors_intranet' UNION ALL
    SELECT 'entitats' UNION ALL
    SELECT 'entitats_resp' UNION ALL
    SELECT 'funcionalitats' UNION ALL
    SELECT 'motiu_canvi' UNION ALL
    SELECT 'params' UNION ALL
    SELECT 'pendents' UNION ALL
    SELECT 'rols' UNION ALL
    SELECT 'usuaris' UNION ALL
    SELECT 'xarxes_dates' UNION ALL
    SELECT 'intra_user_role' UNION ALL
    SELECT 'intra_role_permission' UNION ALL
    SELECT 'intra_sif_action_journal' UNION ALL
    SELECT 'intra_apartat_permission'
)
SELECT e.table_name AS missing_table
FROM expected AS e
LEFT JOIN information_schema.TABLES AS t
    ON t.TABLE_SCHEMA = 'intra_dev'
   AND t.TABLE_TYPE = 'BASE TABLE'
   AND t.TABLE_NAME = e.table_name
WHERE t.TABLE_NAME IS NULL
ORDER BY e.table_name;

-- B: taules actuals NO INCLOSES a les 15 de l'objectiu.
WITH expected AS (
    SELECT 'apartats' AS table_name UNION ALL
    SELECT 'codis_errors_intranet' UNION ALL
    SELECT 'entitats' UNION ALL
    SELECT 'entitats_resp' UNION ALL
    SELECT 'funcionalitats' UNION ALL
    SELECT 'motiu_canvi' UNION ALL
    SELECT 'params' UNION ALL
    SELECT 'pendents' UNION ALL
    SELECT 'rols' UNION ALL
    SELECT 'usuaris' UNION ALL
    SELECT 'xarxes_dates' UNION ALL
    SELECT 'intra_user_role' UNION ALL
    SELECT 'intra_role_permission' UNION ALL
    SELECT 'intra_sif_action_journal' UNION ALL
    SELECT 'intra_apartat_permission'
)
SELECT t.TABLE_NAME AS unexpected_table
FROM information_schema.TABLES AS t
LEFT JOIN expected AS e ON e.table_name = t.TABLE_NAME
WHERE t.TABLE_SCHEMA = 'intra_dev'
  AND t.TABLE_TYPE = 'BASE TABLE'
  AND e.table_name IS NULL
ORDER BY t.TABLE_NAME;

-- C: inventari exacte de taules i tipus.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'intra_dev' AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

-- D: claus primàries de taules existents, necessàries per afegir les FK de permisos.
SELECT TABLE_NAME, CONSTRAINT_NAME,
       GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ', ') AS key_columns
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'intra_dev'
  AND CONSTRAINT_NAME = 'PRIMARY'
  AND TABLE_NAME IN ('apartats','rols','usuaris','funcionalitats',
                     'intra_user_role','intra_role_permission',
                     'intra_sif_action_journal')
GROUP BY TABLE_NAME, CONSTRAINT_NAME
ORDER BY TABLE_NAME;

-- E: columnes necessàries per a la futura migració 000001; només metadades.
SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE, c.IS_NULLABLE
FROM information_schema.COLUMNS AS c
WHERE c.TABLE_SCHEMA = 'intra_dev'
AND (
    (c.TABLE_NAME='apartats' AND c.COLUMN_NAME IN ('ID','NIVELL','ID_NIVELL_PARE','ORDRE','URL'))
 OR (c.TABLE_NAME='rols' AND c.COLUMN_NAME='ID')
 OR (c.TABLE_NAME='params' AND c.COLUMN_NAME IN ('PARAM','TIPUS','DATAI','DATAF'))
 OR (c.TABLE_NAME='entitats_resp' AND c.COLUMN_NAME IN ('ID_RESP','DATAI','DATAF'))
 OR (c.TABLE_NAME='entitats' AND c.COLUMN_NAME='RAO')
 OR (c.TABLE_NAME='pendents' AND c.COLUMN_NAME IN ('DOIT','PRIORITAT','DATE_ESTIMATE','DATA_REALITZADA','QUI'))
 OR (c.TABLE_NAME='xarxes_dates' AND c.COLUMN_NAME='DATA')
)
ORDER BY c.TABLE_NAME,c.ORDINAL_POSITION;

-- F: claus foranes i indexos existents. Cap ALTER; examinar duplicats/esquemes parcials.
SELECT TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME,
       GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ', ') AS from_columns
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA='intra_dev'
  AND REFERENCED_TABLE_NAME IS NOT NULL
GROUP BY TABLE_NAME,CONSTRAINT_NAME,REFERENCED_TABLE_NAME
ORDER BY TABLE_NAME,CONSTRAINT_NAME;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ', ') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev'
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- G: cap resultat NO implica permís per executar DDL; revisar A-F i l'export/backup.
