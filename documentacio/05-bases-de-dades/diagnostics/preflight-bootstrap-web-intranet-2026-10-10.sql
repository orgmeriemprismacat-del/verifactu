-- Prisma (2026-10-10). NO CREA NI MODIFICA RES: consultes read-only.
-- Executar a phpMyAdmin en CADA servidor/connexió que contingui els esquemes.
-- Les BDs poden estar en hosts diferents, i un compte sense privilegis pot no
-- veure totes les BDs. "NOT_VISIBLE_OR_ABSENT" no demostra que no existeixin.
WITH expected AS (
 SELECT 'web_dev' AS db_name, 'WEB' AS system_name, 80 AS expected_tables UNION ALL
 SELECT 'web_pre', 'WEB', 80 UNION ALL
 SELECT 'intra_dev', 'INTRANET', 14 UNION ALL
 SELECT 'intra_pre', 'INTRANET', 14
)
SELECT e.system_name,e.db_name,e.expected_tables,
 CASE WHEN s.SCHEMA_NAME IS NULL THEN 'NOT_VISIBLE_OR_ABSENT'
      WHEN COUNT(t.TABLE_NAME)=0 THEN 'EMPTY_CAN_BOOTSTRAP'
      WHEN COUNT(t.TABLE_NAME)=e.expected_tables THEN 'STRUCTURE_TABLE_COUNT_MATCHES'
      ELSE 'STOP_PARTIAL_OR_DIFFERENT_SCHEMA'
 END AS physical_state,
 COUNT(t.TABLE_NAME) AS visible_tables
FROM expected e
LEFT JOIN information_schema.SCHEMATA s ON s.SCHEMA_NAME=e.db_name
LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=e.db_name
 AND t.TABLE_TYPE='BASE TABLE'
GROUP BY e.system_name,e.db_name,e.expected_tables,s.SCHEMA_NAME
ORDER BY e.db_name;

-- Per al destí ja seleccionat a phpMyAdmin. Els noms de BD són els 4
-- permesos. Si no és un d'aquests o retorna NULL, NO importar cap bootstrap.
SELECT DATABASE() AS selected_database,
 CASE
 WHEN DATABASE() IN ('web_dev','web_pre','intra_dev','intra_pre')
 THEN 'TARGET_NAME_ALLOWED'
 ELSE 'STOP_WRONG_OR_NO_TARGET'
 END AS name_gate;

-- Postflight. Confirmar manualment 80 (WEB) o 14 (INTRANET)
-- sense assumir que taules == configuració funcional ni que MyISAM tingui FK.
SELECT COUNT(*) AS base_tables_present,
 SUM(ENGINE = 'MyISAM') AS myisam_tables
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE';

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;
