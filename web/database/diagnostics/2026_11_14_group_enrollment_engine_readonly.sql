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

-- Segona fase: estructura/índexs d'UC-091 i de la idempotència del GRUP.
-- Les consultes no llegeixen contingut de les taules, només information_schema.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'uc091_group_quote_snapshot'
ORDER BY ORDINAL_POSITION;

-- Índexs exactes previstos a les dues migracions canòniques. Si apareix
-- REVIEW, comparar amb els resultats d'informació_schema abans de fer DDL.
-- No assumir que CREATE TABLE IF NOT EXISTS corregeix un índex absent.
SELECT e.TABLE_NAME, e.INDEX_NAME, e.EXPECTED_COLUMNS,
       COALESCE(a.ACTUAL_COLUMNS, 'ABSENT') AS ACTUAL_COLUMNS,
       CASE WHEN a.NON_UNIQUE = 0
                 AND a.ACTUAL_COLUMNS = e.EXPECTED_COLUMNS
            THEN 'OK' ELSE 'REVIEW' END AS INDEX_STATUS
FROM (
  SELECT 'group_enrollment_attempts' AS TABLE_NAME,
         'PRIMARY' AS INDEX_NAME,
         'REQUEST_KEY' AS EXPECTED_COLUMNS
  UNION ALL SELECT 'group_enrollment_attempts',
         'uq_group_enrollment_idpag', 'IDPAG'
  UNION ALL SELECT 'uc091_group_quote_snapshot',
         'PRIMARY', 'IDPAG,REVISION'
  UNION ALL SELECT 'uc091_group_quote_snapshot',
         'uq_uc091_quote_request_key', 'REQUEST_KEY'
) AS e
LEFT JOIN (
  SELECT TABLE_NAME, INDEX_NAME,
         MAX(NON_UNIQUE) AS NON_UNIQUE,
         GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS ACTUAL_COLUMNS
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME IN ('group_enrollment_attempts', 'uc091_group_quote_snapshot')
  GROUP BY TABLE_NAME, INDEX_NAME
) AS a ON a.TABLE_NAME = e.TABLE_NAME AND a.INDEX_NAME = e.INDEX_NAME
ORDER BY e.TABLE_NAME, e.INDEX_NAME;
