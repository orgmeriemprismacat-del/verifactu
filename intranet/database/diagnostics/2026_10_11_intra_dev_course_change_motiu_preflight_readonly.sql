-- Preflight NOMÉS LECTURA per la traçabilitat de motiu_canvi a intra_dev.
-- Executar a phpMyAdmin DESPRÉS d'acabar qualsevol importació en curs.
-- Aquesta consulta pot inspeccionar una BD parcial sense crear/destruir res.
USE `intra_dev`;

SELECT DATABASE() AS database_name, VERSION() AS mysql_version,
       COUNT(*) AS tables_present,
       SUM(TABLE_NAME = 'motiu_canvi') AS has_motiu_canvi,
       SUM(TABLE_NAME = 'model_calendaris') AS has_unused_model_calendaris,
       SUM(TABLE_NAME = 'intra_apartat_permission') AS has_new_permission_table
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE';

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,
       CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='motiu_canvi'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME,NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS index_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='motiu_canvi'
GROUP BY INDEX_NAME,NON_UNIQUE ORDER BY INDEX_NAME;

-- Gate només de FORMA, NO comprova que la importació general s'hagi acabat.
-- Per aplicar 000002 cal:
--  - taula motiu_canvi present
--  - els 6 camps nous absents
--  - els 2 índexs nous absents
--  - resta de la BD completa i importació finalitzada
SELECT
 (SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
        AND TABLE_TYPE='BASE TABLE') AS motiu_table_present,
 (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
        AND COLUMN_NAME IN
        ('SIF_UUID_EVENT','ID_INSC_DESTI','ACTOR_ID','CORRELATION_ID',
         'REASON_CODE','OCCURRED_AT')) AS new_columns_present,
 (SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
        AND INDEX_NAME IN
        ('uq_motiu_canvi_sif_event','idx_motiu_canvi_insc_occurred'))
  AS new_indexes_present;

-- No s'esborra `model_calendaris` si ja estava importada: només no
-- apareixerà a les instal·lacions FUTURES. La seva presència no autoritza DROP.
