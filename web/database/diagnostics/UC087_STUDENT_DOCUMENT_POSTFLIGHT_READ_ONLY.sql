-- UC-087: run separately AFTER an authorized successful migration.
-- PREPARED / NOT EXECUTED; no writes or personal identifiers returned.
SELECT DATABASE() AS selected_web_database, VERSION() AS mysql_version;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME,
       COLLATION_NAME, EXTRA, COLUMN_COMMENT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
  AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')
ORDER BY ORDINAL_POSITION;

SELECT ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions';

SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;

SELECT COUNT(*) AS inscriptions, MAX(CHAR_LENGTH(DNI)) AS max_document_characters,
       SUM(CHAR_LENGTH(DNI)>30) AS historical_documents_over_30,
       SUM(TIPUS_DOCUMENT IS NULL AND PAIS_EMISSOR_DOCUMENT IS NULL) AS unclassified_historical_rows,
       SUM((TIPUS_DOCUMENT IS NULL)<>(PAIS_EMISSOR_DOCUMENT IS NULL)) AS partially_classified_rows,
       SUM(TIPUS_DOCUMENT IS NOT NULL AND CAST(TIPUS_DOCUMENT AS BINARY) NOT IN
         ('DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU')) AS unsupported_types,
       SUM(PAIS_EMISSOR_DOCUMENT IS NOT NULL AND
         (OCTET_LENGTH(PAIS_EMISSOR_DOCUMENT)<>2
          OR NOT REGEXP_LIKE(PAIS_EMISSOR_DOCUMENT,'^[A-Z]{2}$','c'))) AS malformed_issuer_codes
FROM inscripcions;

SELECT COUNT(*) AS active_duplicate_groups
FROM (
  SELECT 1 FROM inscripcions
  WHERE `INSC CURS` IN ('0','1')
  GROUP BY DNI,CURS,ANY,MES HAVING COUNT(*)>1
) AS uc087_existing_duplicate_groups;
-- Compare counts/maxima/indexes/collation with saved preflight while writers
-- remain quiesced; first-time migration must leave every old pair NULL/NULL.
-- The new columns normally use utf8mb4_unicode_ci: do not let its case,
-- accent or PAD SPACE equality hide non-canonical stored classifications.
-- Binary comparison is only for the enum; MySQL 8 ICU receives text with
-- explicit case sensitivity, plus exact byte length, for issuing countries.
-- Country syntax alone does not prove membership in the application catalog.
