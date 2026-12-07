-- UC-017/018 / #2063: només lectura, executar per separat a cada BD WEB
-- web_dev, web_pre i gestio (PROD) seleccionant abans la BD correcta.
-- No retorna dades personals ni executa DDL/DML. La foto versionada no és prova d'entorn.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version,
       @@session.sql_mode AS session_sql_mode,
       @@character_set_connection AS connection_charset,
       @@collation_connection AS connection_collation;

-- Capacitat real i possibles camps de país de domicili/document/fiscal.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_MAXIMUM_LENGTH,
       CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND LOWER(TABLE_NAME) IN ('regal','inscripcions','poblacions','poblacions_validar')
  AND (LOWER(COLUMN_NAME) IN ('cpc','poblec','codi_postal','poblacio','cp','poble')
       OR LOWER(COLUMN_NAME) LIKE '%pais%'
       OR LOWER(COLUMN_NAME) LIKE '%country%'
       OR LOWER(COLUMN_NAME) LIKE '%país%')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Índexs sencers de les taules afectades: revisar claus abans de proposar DDL.
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND LOWER(TABLE_NAME) IN ('regal','inscripcions','poblacions','poblacions_validar')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- Motor i col·lació efectiva.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND LOWER(TABLE_NAME) IN ('regal','inscripcions','poblacions','poblacions_validar')
ORDER BY TABLE_NAME;
