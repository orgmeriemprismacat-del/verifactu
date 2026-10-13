-- DIAGNOSTIC NOMES LECTURA: executar despres de crear les taules.
SELECT DATABASE() AS base_seleccionada;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris');
SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris')
ORDER BY TABLE_NAME, CONSTRAINT_NAME;
SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA='intra_dev'
  AND REFERENCED_TABLE_NAME IS NOT NULL
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris');
SELECT COUNT(*) AS avisos FROM intra_dev.notificacions;
SELECT COUNT(*) AS destinataris FROM intra_dev.notificacions_usuaris;
-- ESPERAT: les 2 taules, 2 FK locals, index UNIQUE d'origen i ambdues buides.
-- Aixo no valida el codi PHP ni la sincronitzacio amb SIF.
