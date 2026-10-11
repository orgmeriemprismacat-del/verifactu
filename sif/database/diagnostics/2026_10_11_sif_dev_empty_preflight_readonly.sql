-- SIF_DEV — comprovacio PREVIA, nomes SELECT, no modifica res.
-- Executar a phpMyAdmin a la mateixa instancia on es vol importar.
-- L'importador sif_dev_mysql8_empty_bootstrap_2026-10-11.sql
-- NOMÉS es pot executar si OBJECT_COUNT=0.
SELECT VERSION() AS mysql_server_version;
SELECT SCHEMA_NAME, DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME
FROM information_schema.SCHEMATA
WHERE SCHEMA_NAME = 'sif_dev';

SELECT
  COUNT(*) AS existing_sif_dev_objects,
  CASE WHEN COUNT(*) = 0 THEN 'GO_ONLY_IF_SIF_DEV_EXISTS_AND_YOU_HAVE_A_BACKUP'
       ELSE 'STOP_SIF_DEV_IS_NOT_EMPTY_DO_NOT_IMPORT_BOOTSTRAP' END AS gate
FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'sif_dev';

SELECT TABLE_NAME, TABLE_TYPE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='sif_dev'
ORDER BY TABLE_NAME;

-- Si ja hi ha taules, NO executar el bootstrap: fer inventari de
-- sif_schema_migration i estudiar migracions additives/reconciliacio.
