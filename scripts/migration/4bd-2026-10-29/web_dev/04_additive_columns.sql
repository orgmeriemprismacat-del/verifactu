-- SNAPSHOT-CANDIDATE 2026-10-29; web_dev existing populated schema ONLY.
-- DBA REVIEW REQUIRED. Original canonical migrations from SHA 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7.
-- Do not run if schema already has these objects or another migration path applied them.
USE `web_dev`;

-- ===== 2026_10_15_usoc_payment_model.sql | source blob b54afee22cefdf0c847f0412a09927c2f333229c =====
-- WEB · Classificació explícita dels dos circuits USOC
-- 2026-10-15 · aplicar abans de desplegar els writers que omplen aquest camp.
-- No deriva la classificació de TIPUS_DESC=4: aquest valor és compartit pels dos circuits.

ALTER TABLE inscripcions
    ADD COLUMN USOC_PAYMENT_MODEL VARCHAR(32) NULL AFTER ENTITAT;

-- Valors admesos pel contracte d'aplicació:
--   AFFILIATE_DISCOUNT : alta ordinària amb descompte d'afiliació; paga l'alumne.
--   ENTITY_FINANCING   : curs personalitzat; alumne paga la seva part i USOC la resta.
--
-- Les files històriques queden NULL deliberadament: s'han de classificar amb evidència
-- del canal/conveni, no inferint automàticament el model a partir de TIPUS_DESC.


-- ===== 2026_10_16_usoc_financing_discount_tariff.sql | source blob ac03b06a0431844158ab7732131fad404e159cd2 =====
-- DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. No prices or agreements are seeded.
-- Apply after 2026_10_16_usoc_enrollment_contract_quote.sql, before the WEB writer.
-- TIPUS=0 keeps the private financing tariff out of the legacy public selector
-- (TIPUS!=0); affiliation continues using TIPUS=4, unchanged.
ALTER TABLE descomptes
    ADD COLUMN USOC_PAYMENT_MODEL VARCHAR(32) NULL,
    ADD COLUMN USOC_COURSE_YEAR SMALLINT UNSIGNED NULL,
    ADD COLUMN USOC_CONTRACT_REF VARCHAR(180) NULL,
    ADD COLUMN USOC_APPROVAL_REF VARCHAR(180) NULL,
    ADD COLUMN USOC_APPROVED_BY VARCHAR(120) NULL,
    ADD INDEX idx_usoc_financing_tariff (ID_PREU, TIPUS, USOC_PAYMENT_MODEL, USOC_COURSE_YEAR);

-- descomptes.PREU is the final contractual price, NOT the discount amount.
-- MODEL=ENTITY_FINANCING, TIPUS=0, exact CURS/MES/year, no TOTS or hours fallback.
-- Existing records stay NULL and are never reclassified automatically.
-- inscripcions and usoc_enrollment_contract_quote must both be InnoDB for
-- enrollment + frozen quote atomicity. Runtime preflight refuses MyISAM.
-- Do not convert historical tables automatically with this migration.


-- ===== 2026_10_24_uc087_student_document_type.sql | source blob ba49f24452098a1c84eec68e25a97ede239e2b57 =====
-- UC-087: typed student documents. PREPARED / NOT EXECUTED.
-- MySQL 8 / InnoDB / selected WEB database only; never run as part of a
-- bootstrap import or on SIF. Backup, quiesce writers and review the read-only
-- UC087_STUDENT_DOCUMENT_{PREFLIGHT,POSTFLIGHT}_READ_ONLY.sql first.
-- DDL implicitly commits; one InnoDB ALTER is atomic, not a PHP transaction.
-- Preserve DNI comparison semantics, attributes and any width already >30.
-- No historical reclassification, identity-key change or physical verification.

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

-- Review the exact statement before executing. The abort marker deliberately
-- fails PREPARE (invalid SQL), so an unsupported/partial schema cannot ALTER.
-- Do not repair partial migrations or SQL modes automatically: reconcile first.
SELECT @uc087_ddl AS reviewed_migration_statement;
PREPARE uc087_student_document_ddl FROM @uc087_ddl;
EXECUTE uc087_student_document_ddl;
DEALLOCATE PREPARE uc087_student_document_ddl;

-- Run the separate postflight and compare the saved preflight before deployment.
-- Do not automatically roll back to VARCHAR(10): that can truncate new documents.


-- ===== 2026_10_26_uc111_outbox_commercial_snapshot.sql | source blob f1ec28174fba62967ce955b3c5fa198200c69aa3 =====
-- PREPARED ONLY. Do not execute without a separate schema/rollout review.
-- Reuse the existing generic outbox; no new JASOM queue or historical backfill.
-- LONGTEXT keeps the exact canonical bytes for SHA2/CAS, unlike JSON storage
-- which may reformat them. NULL historical intents remain unqualified for price.
ALTER TABLE web_sif_integration_outbox
    ADD COLUMN SOURCE_SNAPSHOT_JSON LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    ADD CONSTRAINT chk_web_sif_source_snapshot_json
        CHECK (SOURCE_SNAPSHOT_JSON IS NULL OR JSON_VALID(SOURCE_SNAPSHOT_JSON));

