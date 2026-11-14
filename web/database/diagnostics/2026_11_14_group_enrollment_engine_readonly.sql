-- UC-118 / UC-091 — Diagnòstic EXCLUSIVAMENT DE LECTURA en phpMyAdmin.
-- Seleccionar abans la base de dades web_dev; no usar-la a producció.
-- No SELECT de dades personals ni params.VALOR. No DDL / DML / LOCK.
SELECT DATABASE() AS selected_database;

-- Les vuit taules que Uc118GroupStorageEngineGuard exigeix InnoDB.
-- Si falta una fila, es retorna MISSING (no s'oculta el problema).
SELECT required_table, COALESCE(t.ENGINE, 'ABSENT') AS actual_engine,
       CASE
         WHEN t.TABLE_NAME IS NULL THEN 'MISSING'
         WHEN UPPER(t.ENGINE) <> 'INNODB' OR t.ENGINE IS NULL THEN 'WRONG_ENGINE'
         ELSE 'OK'
       END AS verdict
FROM (
  SELECT 'respGrups' AS required_table
  UNION ALL SELECT 'inscripcions'
  UNION ALL SELECT 'poblacions_validar'
  UNION ALL SELECT 'group_enrollment_attempts'
  UNION ALL SELECT 'curs'
  UNION ALL SELECT 'preu'
  UNION ALL SELECT 'descomptes_grup'
  UNION ALL SELECT 'uc091_group_quote_snapshot'
) AS expected
LEFT JOIN information_schema.TABLES AS t
  ON t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = expected.required_table
ORDER BY FIELD(expected.required_table,
    'respGrups', 'inscripcions', 'poblacions_validar',
    'group_enrollment_attempts', 'curs', 'preu',
    'descomptes_grup', 'uc091_group_quote_snapshot');

-- Si el journal existeix, contrastar columnes amb la migració canònica
-- web/database/migrations/2026_10_14_group_enrollment_idempotency.sql.
SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'group_enrollment_attempts'
ORDER BY ORDINAL_POSITION;

-- Verificar PRIMARY KEY REQUEST_KEY i unicitat IDPAG sense llegir contingut.
SELECT INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS index_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'group_enrollment_attempts'
GROUP BY INDEX_NAME, NON_UNIQUE
ORDER BY INDEX_NAME;

-- Si el journal és MISSING: preparar revisió/backup i la migració canònica.
-- Si és WRONG_ENGINE: NO executar CREATE TABLE IF NOT EXISTS perquè no corregeix motor.
-- En cap cas aplicar ALTER/CREATE a cegues ni reintentar una matrícula existent.
