-- UC-106: metadades del schema WEB seleccionat, sense dades personals.
-- Lectura autoritzada DEV/PRE més endavant. No fa USE/DDL/DML.
-- No certifica la correspondència entre Moodle i WEB.

SELECT DATABASE() AS web_schema, VERSION() AS mysql_version;

SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'inscripcions'
  AND COLUMN_NAME IN ('ID', 'IDPAG', 'usuari')
ORDER BY ORDINAL_POSITION;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'inscripcions';

SELECT INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'inscripcions'
  AND COLUMN_NAME IN ('ID', 'IDPAG', 'usuari')
ORDER BY INDEX_NAME, SEQ_IN_INDEX;
