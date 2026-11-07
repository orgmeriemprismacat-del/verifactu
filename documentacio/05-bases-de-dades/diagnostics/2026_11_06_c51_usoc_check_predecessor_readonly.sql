-- PRISMA C51 / #1604 · Diagnosi de CHECK USOC abans de la primera migració pendent.
-- NOMÉS SELECT: ni ALTER, ni UPDATE, ni DML, ni canvi del ledger fiscal.
-- Esquema fix sif_dev: no depèn de la BD seleccionada a phpMyAdmin.
WITH esperats AS (
    SELECT 'chk_usoc_lifecycle_operation' AS CHECK_NAME
    UNION ALL
    SELECT 'chk_usoc_lifecycle_state'
)
SELECT e.CHECK_NAME,
       COALESCE(t.TABLE_NAME, 'NO_VISIBLE') AS TAULA_REAL,
       COALESCE(t.CONSTRAINT_TYPE, 'NO_VISIBLE') AS TIPUS,
       COALESCE(t.ENFORCED, 'NO_VISIBLE') AS ENFORCED,
       c.CHECK_CLAUSE AS CLAUSULA_REAL,
       (SELECT COUNT(*)
          FROM sif_dev.sif_schema_migration
         WHERE MIGRATION_FILE = '2026_10_02_000032_add_usoc_lifecycle_execution.sql'
           AND SHA256 = '62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c'
       ) AS MIGRACIO_BASE_ORIGINAL_VALIDADA,
       (SELECT COUNT(*)
          FROM sif_dev.sif_schema_migration
         WHERE MIGRATION_FILE = '2026_10_02_000033_allow_usoc_course_change_execution.sql'
       ) AS PRIMERA_MIGRACIO_PENDENT_REGISTRADA,
       (SELECT COUNT(*) FROM sif_dev.usoc_lifecycle_execution) AS REGISTRES_USOC
FROM esperats e
LEFT JOIN information_schema.TABLE_CONSTRAINTS t
  ON t.CONSTRAINT_SCHEMA = 'sif_dev'
 AND t.TABLE_NAME = 'usoc_lifecycle_execution'
 AND t.CONSTRAINT_NAME = e.CHECK_NAME
LEFT JOIN information_schema.CHECK_CONSTRAINTS c
  ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA
 AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME
ORDER BY e.CHECK_NAME;
