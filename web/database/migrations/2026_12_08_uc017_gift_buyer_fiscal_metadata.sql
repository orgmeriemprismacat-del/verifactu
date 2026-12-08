-- UC017 / #2137. WEB only, after document and postal migrations, backup and quiesce writers.
-- Replaces the earlier JSON proposal. No automatic backfill, DROP, or fiscal inference.
-- Existing nonempty legacy JSON requires explicit reconciliation before deploying new code.
SET @uc017_legacy_json = (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND COLUMN_NAME='DADES_FISCALS_COMPRADOR');
SET @uc017_legacy_rows = 0;
SET @uc017_legacy_check = IF(@uc017_legacy_json=1,
 'SELECT COUNT(*) INTO @uc017_legacy_rows FROM regal WHERE DADES_FISCALS_COMPRADOR IS NOT NULL',
 'SELECT 0 INTO @uc017_legacy_rows');
PREPARE uc017_legacy_check_stmt FROM @uc017_legacy_check;
EXECUTE uc017_legacy_check_stmt;
DEALLOCATE PREPARE uc017_legacy_check_stmt;

SELECT COUNT(*), COALESCE(SUM(
 (COLUMN_NAME='PROVINCIAC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=100 AND IS_NULLABLE='YES' AND EXTRA='')
 OR (COLUMN_NAME='TIPUS_FISCAL_COMPRADOR' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=3 AND IS_NULLABLE='YES' AND EXTRA='')
),0),
 COALESCE(SUM(COLUMN_NAME='PROVINCIAC'),0), COALESCE(SUM(COLUMN_NAME='TIPUS_FISCAL_COMPRADOR'),0)
INTO @uc017_fiscal_present,@uc017_fiscal_compatible,@uc017_has_province,@uc017_has_type
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'
 AND COLUMN_NAME IN ('PROVINCIAC','TIPUS_FISCAL_COMPRADOR');
SET @uc017_fiscal_ready = (
 COALESCE((SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'),'')='InnoDB'
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND EXTRA=''
 AND (
   (COLUMN_NAME='NIFC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=30)
   OR (COLUMN_NAME='TIPUS_DOCUMENT_COMPRADOR' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT_COMPRADOR' AND DATA_TYPE IN ('char','varchar') AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_DOMICILI' AND DATA_TYPE IN ('char','varchar') AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='CPC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=50)
   OR (COLUMN_NAME='POBLEC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=150)
 ))=6
 AND @uc017_fiscal_present=@uc017_fiscal_compatible AND @uc017_legacy_rows=0
);
SET @uc017_metadata_ddl = CASE
 WHEN NOT @uc017_fiscal_ready THEN 'SELECT ''BLOCKED: review prerequisites, column types and legacy JSON count'' AS migration_status'
 WHEN @uc017_fiscal_present=2 THEN 'SELECT ''UC017_BUYER_FISCAL_COLUMNS_ALREADY_APPLIED'' AS migration_status'
 ELSE CONCAT('ALTER TABLE regal ',
  IF(@uc017_has_province=0,'ADD COLUMN PROVINCIAC VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL',''),
  IF(@uc017_has_province=0 AND @uc017_has_type=0,', ',''),
  IF(@uc017_has_type=0,'ADD COLUMN TIPUS_FISCAL_COMPRADOR VARCHAR(3) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL',''))
END;
SELECT DATABASE() AS selected_database, @uc017_fiscal_ready AS prerequisites_ready,
 @uc017_legacy_rows AS legacy_json_rows_requiring_review, @uc017_fiscal_present AS fiscal_columns_present,
 @uc017_fiscal_compatible AS compatible_columns, @uc017_metadata_ddl AS reviewed_migration_statement;
PREPARE uc017_metadata_stmt FROM @uc017_metadata_ddl;
EXECUTE uc017_metadata_stmt;
DEALLOCATE PREPARE uc017_metadata_stmt;
-- Confirm actual state, not just successful PREPARE/EXECUTE.
SELECT CASE
 WHEN @uc017_fiscal_ready=1 AND (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND EXTRA=''
 AND (
   (COLUMN_NAME='NIFC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=30)
   OR (COLUMN_NAME='TIPUS_DOCUMENT_COMPRADOR' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT_COMPRADOR' AND DATA_TYPE IN ('char','varchar') AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_DOMICILI' AND DATA_TYPE IN ('char','varchar') AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='CPC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=50)
   OR (COLUMN_NAME='POBLEC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=150)
   OR (COLUMN_NAME='PROVINCIAC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=100 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='TIPUS_FISCAL_COMPRADOR' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=3 AND IS_NULLABLE='YES')
 ))=8
 THEN 'UC017_BUYER_FISCAL_COLUMNS_READY'
 ELSE 'BLOCKED_BUYER_FISCAL_COLUMNS_NOT_READY'
 END AS fiscal_postflight_status;
-- Verify both columns exist and no BLOCKED result before publishing WEB/PAY.
