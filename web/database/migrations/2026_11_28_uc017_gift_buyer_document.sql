-- UC-017/087: typed buyer documents in regal. Not fiscal recipient data. PREPARED / NOT EXECUTED.
-- MySQL 8 / InnoDB / selected WEB database only; never run as part of a
-- bootstrap import or on SIF. Backup, quiesce writers and review the read-only
-- UC017_GIFT_BUYER_DOCUMENT_PREFLIGHT_READ_ONLY.sql first.
-- DDL implicitly commits; one InnoDB ALTER is atomic, not a PHP transaction.
-- Preserve NIFC comparison semantics, attributes and any width already >30.
-- No historical reclassification, identity-key change or physical verification.
-- NIFC width/collation/default are preserved unless the width must increase.
-- Check all dependent indexes and WEB/PAY/SIF readers before deployment.
-- No buyer country is copied to the fiscal recipient. IDOtro remains OFF.

SELECT MAX(CASE WHEN COLUMN_NAME='NIFC' THEN DATA_TYPE END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN CHARACTER_MAXIMUM_LENGTH END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN IS_NULLABLE END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN CHARACTER_SET_NAME END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN COLLATION_NAME END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN COLUMN_DEFAULT END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN COLUMN_COMMENT END),
       MAX(CASE WHEN COLUMN_NAME='NIFC' THEN EXTRA END),
       SUM(COLUMN_NAME IN ('TIPUS_DOCUMENT_COMPRADOR','PAIS_EMISSOR_DOCUMENT_COMPRADOR')),
       SUM((COLUMN_NAME='TIPUS_DOCUMENT_COMPRADOR' AND DATA_TYPE='varchar'
            AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES' AND EXTRA='')
        OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT_COMPRADOR' AND DATA_TYPE IN ('char','varchar')
            AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES' AND EXTRA=''))
INTO @uc017_buyer_dni_type, @uc017_buyer_dni_length, @uc017_buyer_dni_nullable,
     @uc017_buyer_dni_charset, @uc017_buyer_dni_collation, @uc017_buyer_dni_default,
     @uc017_buyer_dni_comment, @uc017_buyer_dni_extra, @uc017_buyer_new_columns, @uc017_buyer_ready_columns
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'
  AND COLUMN_NAME IN ('NIFC','TIPUS_DOCUMENT_COMPRADOR','PAIS_EMISSOR_DOCUMENT_COMPRADOR');

SET @uc017_buyer_ddl = CASE
  WHEN (SELECT ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal')='InnoDB'
    AND @uc017_buyer_dni_type='varchar' AND @uc017_buyer_dni_nullable IN ('YES','NO')
    AND @uc017_buyer_dni_extra=''
    AND @uc017_buyer_dni_charset REGEXP '^[A-Za-z0-9_]+$'
    AND @uc017_buyer_dni_collation REGEXP '^[A-Za-z0-9_]+$'
  THEN CASE
    WHEN @uc017_buyer_new_columns=2 AND @uc017_buyer_ready_columns=2 AND @uc017_buyer_dni_length>=30
      THEN 'SELECT ''UC017_BUYER_ALREADY_APPLIED'' AS migration_status'
    WHEN @uc017_buyer_new_columns=0 AND @uc017_buyer_dni_length>0
      THEN CONCAT('ALTER TABLE `regal` MODIFY COLUMN `NIFC` VARCHAR(',
        GREATEST(30, @uc017_buyer_dni_length), ') CHARACTER SET `', @uc017_buyer_dni_charset,
        '` COLLATE `', @uc017_buyer_dni_collation, '` ', IF(@uc017_buyer_dni_nullable='YES', 'NULL', 'NOT NULL'),
        IF(@uc017_buyer_dni_default IS NULL, IF(@uc017_buyer_dni_nullable='YES', ' DEFAULT NULL', ''), CONCAT(' DEFAULT ', IF(FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)>0,
          CONCAT(CHAR(39), REPLACE(@uc017_buyer_dni_default, CHAR(39), CONCAT(CHAR(39),CHAR(39))), CHAR(39)),
          QUOTE(@uc017_buyer_dni_default)))),
        ' COMMENT ', IF(FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)>0,
          CONCAT(CHAR(39), REPLACE(@uc017_buyer_dni_comment, CHAR(39), CONCAT(CHAR(39),CHAR(39))), CHAR(39)),
          QUOTE(@uc017_buyer_dni_comment)),
        ', ADD COLUMN `TIPUS_DOCUMENT_COMPRADOR` VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `NIFC`',
        ', ADD COLUMN `PAIS_EMISSOR_DOCUMENT_COMPRADOR` CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `TIPUS_DOCUMENT_COMPRADOR`')
    ELSE 'SELECT ''BLOCKED: UC017 buyer document schema; inspect diagnostic result'' AS migration_status'
  END
  ELSE 'SELECT ''BLOCKED: UC017 buyer document schema; inspect diagnostic result'' AS migration_status'
END;

-- A blocked schema yields a read-only status, not intentionally invalid SQL.
-- Do not treat BLOCKED as successful; reconcile the reported condition first.
SELECT DATABASE() AS selected_database, @@SESSION.sql_mode AS sql_mode,
  (SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal') AS engine,
  @uc017_buyer_dni_type AS nifc_type, @uc017_buyer_dni_length AS nifc_length,
  @uc017_buyer_dni_nullable AS nifc_nullable, @uc017_buyer_dni_extra AS nifc_extra,
  @uc017_buyer_dni_charset AS nifc_charset, @uc017_buyer_dni_collation AS nifc_collation,
  @uc017_buyer_new_columns AS document_columns_present, @uc017_buyer_ready_columns AS document_columns_compatible,
  CASE
    WHEN COALESCE((SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'),'') <> 'InnoDB' THEN 'BLOCKED_TABLE_OR_ENGINE'
    WHEN COALESCE(@uc017_buyer_dni_type,'') <> 'varchar' OR COALESCE(@uc017_buyer_dni_length,0)=0 THEN 'BLOCKED_NIFC_TYPE_OR_LENGTH'
    WHEN COALESCE(@uc017_buyer_dni_extra,'MISSING') <> '' THEN 'BLOCKED_NIFC_EXTRA_REVIEW_SHOW_CREATE_TABLE'
    WHEN COALESCE(@uc017_buyer_dni_nullable,'') NOT IN ('YES','NO') OR COALESCE(@uc017_buyer_dni_charset,'') NOT REGEXP '^[A-Za-z0-9_]+$' OR COALESCE(@uc017_buyer_dni_collation,'') NOT REGEXP '^[A-Za-z0-9_]+$' THEN 'BLOCKED_NIFC_ATTRIBUTES'
    WHEN @uc017_buyer_new_columns NOT IN (0,2) OR (@uc017_buyer_new_columns=2 AND (@uc017_buyer_ready_columns<>2 OR @uc017_buyer_dni_length<30)) THEN 'BLOCKED_PARTIAL_OR_INCOMPATIBLE_DOCUMENT_SCHEMA'
    ELSE 'READY_OR_ALREADY_APPLIED'
  END AS preflight_status,
  @uc017_buyer_ddl AS reviewed_migration_statement;
PREPARE uc017_buyer_document_ddl FROM @uc017_buyer_ddl;
EXECUTE uc017_buyer_document_ddl;
DEALLOCATE PREPARE uc017_buyer_document_ddl;
-- Confirm actual schema, also on an idempotent rerun.
SELECT CASE
 WHEN COALESCE((SELECT ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'),'')='InnoDB'
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND EXTRA=''
 AND (
   (COLUMN_NAME='NIFC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=30)
   OR (COLUMN_NAME='TIPUS_DOCUMENT_COMPRADOR' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT_COMPRADOR' AND DATA_TYPE IN ('char','varchar') AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES')
 ))=3
 THEN 'UC017_BUYER_DOCUMENT_READY'
 ELSE 'BLOCKED_BUYER_DOCUMENT_NOT_READY'
 END AS document_postflight_status;

-- Run the separate postflight and compare the saved preflight before deployment.
-- Do not automatically roll back to VARCHAR(10): that can truncate new documents.
