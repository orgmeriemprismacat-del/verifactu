-- WEB · camps i restriccions de taules existents
-- SOURCE_ONLY: DDL canònic per revisar; NO importar aquest fitxer directament.
-- Aplicació: additive_schema_runner.py amb pla físic revisat.
-- L'executor conserva objectes equivalents i atura parcials/divergents.
-- Cap dades, seed, recompte IDPAG ni escriptura al ledger.

-- operation: alter:2026_10_15_usoc_payment_model.sql
-- source: web/database/migrations/2026_10_15_usoc_payment_model.sql
-- source_sha256: b8674be2d2491753192c748e89f0a6c3c048762d7502b58a57c5aa0706e77277
ALTER TABLE inscripcions
    ADD COLUMN USOC_PAYMENT_MODEL VARCHAR(32) NULL AFTER ENTITAT;

-- operation: alter:2026_10_16_usoc_financing_discount_tariff.sql
-- source: web/database/migrations/2026_10_16_usoc_financing_discount_tariff.sql
-- source_sha256: 87d712d5f9933398909f9ad469fe68d1b404459052fcb67cecdff4594a363b48
ALTER TABLE descomptes
    ADD COLUMN USOC_PAYMENT_MODEL VARCHAR(32) NULL,
    ADD COLUMN USOC_COURSE_YEAR SMALLINT UNSIGNED NULL,
    ADD COLUMN USOC_CONTRACT_REF VARCHAR(180) NULL,
    ADD COLUMN USOC_APPROVAL_REF VARCHAR(180) NULL,
    ADD COLUMN USOC_APPROVED_BY VARCHAR(120) NULL,
    ADD INDEX idx_usoc_financing_tariff (ID_PREU, TIPUS, USOC_PAYMENT_MODEL, USOC_COURSE_YEAR);

-- operation: alter:2026_10_24_uc087_student_document_type.sql
-- source: web/database/migrations/2026_10_24_uc087_student_document_type.sql
-- source_sha256: 618deebbc10632431f00cc5134eda1570f1a56393ec4620a6ce66fbceb71e1b6
SELECT MAX(CASE WHEN COLUMN_NAME='DNI' THEN DATA_TYPE END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN CHARACTER_MAXIMUM_LENGTH END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN IS_NULLABLE END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN CHARACTER_SET_NAME END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN COLLATION_NAME END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN COLUMN_DEFAULT END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN COLUMN_COMMENT END),
       MAX(CASE WHEN COLUMN_NAME='DNI' THEN EXTRA END),
       SUM(COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')),
       SUM((COLUMN_NAME='TIPUS_DOCUMENT' AND DATA_TYPE='varchar'
            AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES' AND EXTRA='')
        OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT' AND DATA_TYPE IN ('char','varchar')
            AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES' AND EXTRA=''))
INTO @uc087_dni_type, @uc087_dni_length, @uc087_dni_nullable,
     @uc087_dni_charset, @uc087_dni_collation, @uc087_dni_default,
     @uc087_dni_comment, @uc087_dni_extra, @uc087_new_columns, @uc087_ready_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
  AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT');

SET @uc087_ddl = CASE
  WHEN (SELECT ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions')='InnoDB'
    AND @uc087_dni_type='varchar' AND @uc087_dni_nullable='NO'
    AND @uc087_dni_extra=''
    AND @uc087_dni_charset REGEXP '^[A-Za-z0-9_]+$'
    AND @uc087_dni_collation REGEXP '^[A-Za-z0-9_]+$'
  THEN CASE
    WHEN @uc087_new_columns=2 AND @uc087_ready_columns=2 AND @uc087_dni_length>=30
      THEN 'SELECT ''UC087_ALREADY_APPLIED'' AS migration_status'
    WHEN @uc087_new_columns=0 AND @uc087_dni_length>0
      AND FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)=0
      THEN CONCAT('ALTER TABLE `inscripcions` MODIFY COLUMN `DNI` VARCHAR(',
        GREATEST(30, @uc087_dni_length), ') CHARACTER SET `', @uc087_dni_charset,
        '` COLLATE `', @uc087_dni_collation, '` NOT NULL',
        IF(@uc087_dni_default IS NULL, '', CONCAT(' DEFAULT ', QUOTE(@uc087_dni_default))),
        ' COMMENT ', QUOTE(@uc087_dni_comment),
        ', ADD COLUMN `TIPUS_DOCUMENT` VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `DNI`',
        ', ADD COLUMN `PAIS_EMISSOR_DOCUMENT` CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `TIPUS_DOCUMENT`')
    ELSE 'UC087_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'
  END
  ELSE 'UC087_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'
END;

SELECT @uc087_ddl AS reviewed_migration_statement;

PREPARE uc087_student_document_ddl FROM @uc087_ddl;

EXECUTE uc087_student_document_ddl;

DEALLOCATE PREPARE uc087_student_document_ddl;

-- operation: alter:2026_10_26_uc111_outbox_commercial_snapshot.sql
-- source: web/database/migrations/2026_10_26_uc111_outbox_commercial_snapshot.sql
-- source_sha256: bd0c798d3238740006c238a4a8a333fb837bd0a4d1d2e619e0954e4cfa6c2f6a
ALTER TABLE web_sif_integration_outbox
    ADD COLUMN SOURCE_SNAPSHOT_JSON LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    ADD CONSTRAINT chk_web_sif_source_snapshot_json
        CHECK (SOURCE_SNAPSHOT_JSON IS NULL OR JSON_VALID(SOURCE_SNAPSHOT_JSON));
