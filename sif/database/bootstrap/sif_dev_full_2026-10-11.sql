-- PrisMa SIF - Bootstrap MANUAL EXCLUSIU PER A sif_dev BUIDA
-- Font: migracions originals de sif/database/migrations, capturades en aquesta branca.
-- NO executar en sif_test/sif_pre/factures, ni en sif_dev amb cap taula existent.
-- NO és un ALTER incremental ni substitueix inventari previ.
-- IMPORTANT: phpMyAdmin executa múltiples instruccions; desmarcar 'ignorar errors'.
-- Un error implica STOP: no reprendre sense diagnosticar DDL parcial i ledger.
USE `sif_dev`;

SET @sif_dev_existing_tables = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = 'sif_dev' AND TABLE_TYPE = 'BASE TABLE'
);
SET @sif_dev_preflight_sql = IF(
  @sif_dev_existing_tables = 0,
  'SELECT ''BOOTSTRAP SIF_DEV PRECHECK OK'' AS result',
  'SELECT * FROM `ERROR_STOP_SIF_DEV_MUST_BE_EMPTY_BEFORE_BOOTSTRAP`'
);
PREPARE sif_dev_preflight_stmt FROM @sif_dev_preflight_sql;
EXECUTE sif_dev_preflight_stmt;
DEALLOCATE PREPARE sif_dev_preflight_stmt;

CREATE TABLE sif_schema_migration (
    MIGRATION_FILE VARCHAR(255) NOT NULL PRIMARY KEY,
    SHA256 CHAR(64) NOT NULL,
    APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

