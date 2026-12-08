-- UC017 / #2137 / #2138. Read-only WEB preflight; no PII output, no writes.
-- Run on the selected WEB schema even BEFORE the postal/document migrations.
SELECT DATABASE() AS selected_schema;
SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal';

SELECT expected.column_name AS required_column,
       c.DATA_TYPE, c.CHARACTER_MAXIMUM_LENGTH, c.IS_NULLABLE, c.EXTRA,
       CASE WHEN c.COLUMN_NAME IS NULL THEN 'MISSING' ELSE 'PRESENT' END AS schema_status
FROM (
    SELECT 'NOMC' AS column_name UNION ALL SELECT 'NIFC' UNION ALL
    SELECT 'MAILC' UNION ALL SELECT 'ADRECAC' UNION ALL SELECT 'CPC' UNION ALL
    SELECT 'POBLEC' UNION ALL SELECT 'PAIS_DOMICILI' UNION ALL
    SELECT 'TIPUS_DOCUMENT_COMPRADOR' UNION ALL SELECT 'PAIS_EMISSOR_DOCUMENT_COMPRADOR' UNION ALL
    SELECT 'PROVINCIAC' UNION ALL SELECT 'TIPUS_FISCAL_COMPRADOR' UNION ALL SELECT 'FACT_REL'
) AS expected
LEFT JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA=DATABASE() AND c.TABLE_NAME='regal' AND c.COLUMN_NAME=expected.column_name
ORDER BY expected.column_name;

-- A missing field is NOT equivalent to zero unknown values.
-- Build expressions exclusively from fixed SQL literals; do not reference absent columns.
SET @uc017_has_table = (SELECT COUNT(*) FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND TABLE_TYPE='BASE TABLE');
SET @uc017_has_country = (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND COLUMN_NAME='PAIS_DOMICILI');
SET @uc017_has_doc = (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'
 AND COLUMN_NAME IN ('TIPUS_DOCUMENT_COMPRADOR','PAIS_EMISSOR_DOCUMENT_COMPRADOR'));
SET @uc017_has_fiscal = (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND COLUMN_NAME IN ('PROVINCIAC','TIPUS_FISCAL_COMPRADOR'));
SET @uc017_has_legacy_json = (SELECT COUNT(*) FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal' AND COLUMN_NAME='DADES_FISCALS_COMPRADOR');
SET @uc017_preflight_sql = IF(@uc017_has_table=1,
 CONCAT('SELECT COUNT(*) AS gifts, ',
 IF(@uc017_has_country=1,
    'COALESCE(SUM(PAIS_DOMICILI IS NULL OR TRIM(PAIS_DOMICILI) = ''''),0)', 'NULL'),
 ' AS unknown_country, ',
 IF(@uc017_has_doc=2,
    'COALESCE(SUM(TIPUS_DOCUMENT_COMPRADOR IS NULL OR TRIM(TIPUS_DOCUMENT_COMPRADOR) = '''' OR PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NULL OR TRIM(PAIS_EMISSOR_DOCUMENT_COMPRADOR) = ''''),0)', 'NULL'),
 ' AS unknown_document_type, ',
 IF(@uc017_has_fiscal=2,'COALESCE(SUM(PROVINCIAC IS NULL OR TIPUS_FISCAL_COMPRADOR IS NULL),0)','NULL'),
 ' AS unknown_fiscal_metadata, ',
 IF(@uc017_has_legacy_json=1,'COALESCE(SUM(DADES_FISCALS_COMPRADOR IS NOT NULL),0)','0'),
 ' AS legacy_json_rows_requiring_review FROM regal'),
 'SELECT NULL AS gifts, NULL AS unknown_country, NULL AS unknown_document_type, NULL AS unknown_fiscal_metadata, NULL AS legacy_json_rows_requiring_review');
PREPARE uc017_preflight_stmt FROM @uc017_preflight_sql;
EXECUTE uc017_preflight_stmt;
DEALLOCATE PREPARE uc017_preflight_stmt;
-- NULL count means unavailable because the table/column does not exist.
-- Review aggregate counts only. No historical backfill or schema mutation.
