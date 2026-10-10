-- PrisMa: inspecció no destructiva després d'import fallit #1253.
-- Executeu aquest SQL al phpMyAdmin corresponent al DEV; NO fa DROP, ALTER, INSERT ni UPDATE.
-- Si la BD no existeix, aquest USE donarà error i no s'ha d'utilitzar producció.
USE `intra_dev`;
SELECT DATABASE() AS selected_db,
       COUNT(*) AS existing_tables,
       15 AS greenfield_expected_tables,
       SUM(TABLE_NAME IN ('apartats_', 'calendari_moduls')) AS obsolete_legacy_tables_present,
       CASE WHEN COUNT(*)=0 THEN 'EMPTY_CAN_IMPORT_CORRECTED_SQL'
            ELSE 'STOP_EXISTING_TABLES_REVIEW_BEFORE_REIMPORT'
       END AS safe_next_action
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE';

-- Retornar la llista exacta per poder determinar si cal una reparació incremental.
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,CREATE_TIME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;

-- Les files reals no es poden deduir de TABLE_ROWS per a InnoDB;
-- si surt una taula obsoleta, inspeccionar-ne el COUNT(*) abans de plantejar cap esborrat.
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,CHARACTER_SET_NAME,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN ('apartats_', 'calendari_moduls')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
