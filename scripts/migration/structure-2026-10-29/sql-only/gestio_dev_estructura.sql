-- GESTIO: NOMES ESTRUCTURA. Delta de gestio_dev (5).sql, 29/10/2026.
-- Unic canvi: estat MyISAM -> InnoDB; conservar columnes, index, ID i files.
-- Seleccionar la BD al client. No USE, DML, seeds, staging UC011 o ledger.
-- Executar amb els escriptors aturats i copia de seguretat; aturar-se a qualsevol error.
-- Dates zero incompatibles amb sql_mode requereixen revisio; no es normalitzen.
-- Font: gestio/database/migrations/2026_10_29_estat_transactional_engine.sql
-- SHA256: 45c9230695be59b5e6398ed94a6bd9df8099c74ebe3522c07d9cf245c23f56f8

SET @prisma_estat_lock_name = CONCAT('prisma:gestio-estat-engine:', LEFT(SHA2(DATABASE(),256),24));
SET @prisma_estat_lock = GET_LOCK(@prisma_estat_lock_name,0);
SET @prisma_estat_valid = (
  DATABASE() IS NOT NULL
  AND (DATABASE()='gestio_dev' OR DATABASE() REGEXP '^migration_lab_[A-Za-z0-9_]+$')
  AND @@SESSION.autocommit=1
  AND @prisma_estat_lock = 1
  AND (SELECT COUNT(*) FROM information_schema.TABLES
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat' AND TABLE_TYPE='BASE TABLE'
         AND ENGINE IN ('MyISAM','InnoDB') AND TABLE_COLLATION='utf8mb4_0900_ai_ci'
         AND CREATE_OPTIONS='') = 1
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat') = 5
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS c
       WHERE c.TABLE_SCHEMA=DATABASE() AND c.TABLE_NAME='estat' AND (
      (c.ORDINAL_POSITION = 1 AND c.COLUMN_NAME = 'ID' AND c.COLUMN_TYPE = 'int' AND c.IS_NULLABLE = 'NO' AND c.COLUMN_DEFAULT IS NULL AND c.EXTRA = 'auto_increment' AND c.CHARACTER_SET_NAME IS NULL AND c.COLLATION_NAME IS NULL AND c.GENERATION_EXPRESSION = '')
      OR (c.ORDINAL_POSITION = 2 AND c.COLUMN_NAME = 'DNI' AND c.COLUMN_TYPE = 'varchar(20)' AND c.IS_NULLABLE = 'NO' AND c.COLUMN_DEFAULT IS NULL AND c.EXTRA = '' AND c.CHARACTER_SET_NAME = 'utf8mb4' AND c.COLLATION_NAME = 'utf8mb4_0900_ai_ci' AND c.GENERATION_EXPRESSION = '')
      OR (c.ORDINAL_POSITION = 3 AND c.COLUMN_NAME = 'SITUACIO' AND c.COLUMN_TYPE = 'varchar(400)' AND c.IS_NULLABLE = 'NO' AND c.COLUMN_DEFAULT IS NULL AND c.EXTRA = '' AND c.CHARACTER_SET_NAME = 'utf8mb4' AND c.COLLATION_NAME = 'utf8mb4_0900_ai_ci' AND c.GENERATION_EXPRESSION = '')
      OR (c.ORDINAL_POSITION = 4 AND c.COLUMN_NAME = 'DATA' AND c.COLUMN_TYPE = 'date' AND c.IS_NULLABLE = 'NO' AND c.COLUMN_DEFAULT IS NULL AND c.EXTRA = '' AND c.CHARACTER_SET_NAME IS NULL AND c.COLLATION_NAME IS NULL AND c.GENERATION_EXPRESSION = '')
      OR (c.ORDINAL_POSITION = 5 AND c.COLUMN_NAME = 'observacions' AND c.COLUMN_TYPE = 'text' AND c.IS_NULLABLE = 'YES' AND c.COLUMN_DEFAULT IS NULL AND c.EXTRA = '' AND c.CHARACTER_SET_NAME = 'utf8mb4' AND c.COLLATION_NAME = 'utf8mb4_0900_ai_ci' AND c.GENERATION_EXPRESSION = '')
       )) = 5
  AND (SELECT COUNT(*) FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat') = 1
  AND (SELECT COUNT(*) FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat' AND INDEX_NAME='PRIMARY'
         AND NON_UNIQUE=0 AND SEQ_IN_INDEX=1 AND COLUMN_NAME='ID' AND COLLATION='A'
         AND SUB_PART IS NULL AND INDEX_TYPE='BTREE' AND IS_VISIBLE='YES' AND EXPRESSION IS NULL) = 1
  AND NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat'
         AND CONSTRAINT_TYPE IN ('FOREIGN KEY','CHECK'))
  AND NOT EXISTS (SELECT 1 FROM information_schema.TRIGGERS
       WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='estat')
  AND NOT EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
       WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='estat')
);
-- Una sentencia intencionadament invalida atura el preflight si hi ha divergencia.
SET @prisma_estat_released_on_error = IF(@prisma_estat_valid,0,RELEASE_LOCK(@prisma_estat_lock_name));
SET @prisma_estat_sql = IF(@prisma_estat_valid, 'DO 0', 'PRISMA_REVIEW_REQUIRED_ESTAT_SCHEMA_OR_LOCK');
PREPARE prisma_estat_preflight FROM @prisma_estat_sql;
EXECUTE prisma_estat_preflight;
DEALLOCATE PREPARE prisma_estat_preflight;

SET @prisma_estat_sql = IF(@prisma_estat_valid AND
  (SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat')='MyISAM',
  'ALTER TABLE estat ENGINE=InnoDB',
  IF(@prisma_estat_valid,'DO 0','PRISMA_REVIEW_REQUIRED_ESTAT_SCHEMA_OR_LOCK'));
PREPARE prisma_estat_ddl FROM @prisma_estat_sql;
EXECUTE prisma_estat_ddl;
DEALLOCATE PREPARE prisma_estat_ddl;

SET @prisma_estat_sql = IF(@prisma_estat_valid AND
  (SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat')='InnoDB',
  'DO 0','PRISMA_REVIEW_REQUIRED_ESTAT_POSTFLIGHT');
PREPARE prisma_estat_postflight FROM @prisma_estat_sql;
EXECUTE prisma_estat_postflight;
DEALLOCATE PREPARE prisma_estat_postflight;
DO RELEASE_LOCK(@prisma_estat_lock_name);
