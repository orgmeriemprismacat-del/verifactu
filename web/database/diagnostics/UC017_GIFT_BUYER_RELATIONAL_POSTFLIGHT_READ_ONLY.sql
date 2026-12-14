-- UC017 / #2158: read-only acceptance of buyer document and contact address; no fiscal columns required.
-- Run with the selected WEB schema. READY means schema only, not payment QA.
SELECT DATABASE() AS selected_schema, VERSION() AS server_version, @@SESSION.sql_mode AS sql_mode;

SELECT expected.column_name,
       c.COLUMN_TYPE, c.IS_NULLABLE, c.CHARACTER_SET_NAME, c.COLLATION_NAME, c.EXTRA,
       CASE
         WHEN c.COLUMN_NAME IS NULL THEN 'MISSING'
         WHEN (CASE WHEN expected.data_type='char_or_varchar'
                     THEN c.DATA_TYPE NOT IN ('char','varchar')
                     ELSE c.DATA_TYPE <> expected.data_type END)
              OR COALESCE(c.CHARACTER_MAXIMUM_LENGTH,0) < expected.min_length
              OR (expected.column_name='PAIS_DOMICILI' AND c.CHARACTER_MAXIMUM_LENGTH<>2)
              OR (expected.column_name='POBLEC' AND c.CHARACTER_SET_NAME<>'utf8mb4')
              OR (expected.must_allow_null=1 AND c.IS_NULLABLE<>'YES')
              OR c.EXTRA <> '' THEN 'REVIEW'
         ELSE 'OK'
       END AS column_status
FROM (
    SELECT 'NIFC' AS column_name,'varchar' AS data_type,30 AS min_length,0 AS must_allow_null
    UNION ALL SELECT 'TIPUS_DOCUMENT_COMPRADOR','varchar',24,1
    UNION ALL SELECT 'PAIS_EMISSOR_DOCUMENT_COMPRADOR','char_or_varchar',2,1
    UNION ALL SELECT 'PAIS_DOMICILI','char',2,1
    UNION ALL SELECT 'PROVINCIAC','varchar',100,1
    UNION ALL SELECT 'CPC','varchar',50,0
    UNION ALL SELECT 'POBLEC','varchar',150,0
) expected
LEFT JOIN information_schema.COLUMNS c
 ON c.TABLE_SCHEMA=DATABASE() AND c.TABLE_NAME='regal' AND c.COLUMN_NAME=expected.column_name
ORDER BY expected.column_name;

SET @uc017_post_legacy = (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND COLUMN_NAME='DADES_FISCALS_COMPRADOR');
SET @uc017_post_legacy_rows = 0;
SET @uc017_post_sql = IF(@uc017_post_legacy=1,
 'SELECT COUNT(*) INTO @uc017_post_legacy_rows FROM regal WHERE DADES_FISCALS_COMPRADOR IS NOT NULL',
 'SELECT 0 INTO @uc017_post_legacy_rows');
PREPARE uc017_post_stmt FROM @uc017_post_sql;
EXECUTE uc017_post_stmt;
DEALLOCATE PREPARE uc017_post_stmt;

SELECT CASE
 WHEN COALESCE((SELECT ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'),'') <> 'InnoDB' THEN 'BLOCKED_TABLE_OR_ENGINE'
 WHEN @uc017_post_legacy_rows<>0 THEN 'BLOCKED_LEGACY_JSON_RECONCILIATION'
 WHEN (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND EXTRA=''
 AND (
   (COLUMN_NAME='NIFC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=30)
   OR (COLUMN_NAME='TIPUS_DOCUMENT_COMPRADOR' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=24 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_EMISSOR_DOCUMENT_COMPRADOR' AND DATA_TYPE IN ('char','varchar') AND CHARACTER_MAXIMUM_LENGTH>=2 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='PAIS_DOMICILI' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=2 AND IS_NULLABLE='YES')
   OR (COLUMN_NAME='CPC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=50)
   OR (COLUMN_NAME='POBLEC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=150 AND CHARACTER_SET_NAME='utf8mb4')
   OR (COLUMN_NAME='PROVINCIAC' AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=100 AND IS_NULLABLE='YES')
 ))<>7 THEN 'BLOCKED_MISSING_OR_INCOMPATIBLE_COLUMN'
 ELSE 'READY_SCHEMA_ONLY'
 END AS schema_status,
 @uc017_post_legacy AS legacy_json_column_present,
 @uc017_post_legacy_rows AS legacy_json_rows_requiring_review;
-- Optional obsolete column: inventory only. It is not a runtime dependency.
SET @uc017_old_type_present=(SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND COLUMN_NAME='TIPUS_FISCAL_COMPRADOR');
SET @uc017_old_type_rows=0;
SET @uc017_old_type_sql=IF(@uc017_old_type_present=1,
 'SELECT COUNT(*) INTO @uc017_old_type_rows FROM regal WHERE TIPUS_FISCAL_COMPRADOR IS NOT NULL',
 'SELECT 0 INTO @uc017_old_type_rows');
PREPARE uc017_old_type_stmt FROM @uc017_old_type_sql;
EXECUTE uc017_old_type_stmt;
DEALLOCATE PREPARE uc017_old_type_stmt;
SELECT @uc017_old_type_present AS obsolete_fiscal_type_column_present,
 @uc017_old_type_rows AS obsolete_fiscal_type_nonnull_rows;
-- No data mutation, no automatic inference, no DROP.
