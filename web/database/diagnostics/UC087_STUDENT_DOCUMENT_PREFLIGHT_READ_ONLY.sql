-- UC-087: operator-run inspection only; PREPARED / NOT EXECUTED.
-- Select the intended WEB database explicitly before running. No USE, DDL,
-- writes, document numbers, emails or student names are returned.
SELECT DATABASE() AS selected_web_database, VERSION() AS mysql_version,
       @@SESSION.sql_mode AS session_sql_mode;

SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions';

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME,
       COLLATION_NAME, EXTRA, COLUMN_COMMENT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;

-- Review any actual FK/custom index before widening; no new academic UNIQUE.
SELECT TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME,
       REFERENCED_TABLE_SCHEMA, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE (TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions')
   OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='inscripcions');

-- Candidate consumers with similarly named document columns: inspect individually;
-- no automatic ALTER of another domain, account key or historical schema.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('DNI','NIF','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT COUNT(*) AS inscriptions, MAX(CHAR_LENGTH(DNI)) AS max_document_characters,
       SUM(CHAR_LENGTH(DNI)>30) AS historical_documents_over_30,
       SUM(DNI='') AS blank_historical_documents
FROM inscripcions;

SELECT COUNT(*) AS active_duplicate_groups
FROM (
  SELECT 1 FROM inscripcions
  WHERE `INSC CURS` IN ('0','1')
  GROUP BY DNI,CURS,ANY,MES HAVING COUNT(*)>1
) AS uc087_existing_duplicate_groups;

SHOW CREATE TABLE inscripcions;
