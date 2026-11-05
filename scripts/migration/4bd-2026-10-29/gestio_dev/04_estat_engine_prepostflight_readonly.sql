-- SELECT ONLY. No identities/person values, no DDL or DML.
-- Run against selected GESTIO schema; engine conversion uses a separately
-- reviewed private plan with all writer processes quiesced and a backup.
SELECT DATABASE() AS selected_schema,VERSION() AS mysql_version;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,CREATE_OPTIONS
FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat';
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat'
ORDER BY ORDINAL_POSITION;
SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;
SELECT COUNT(*) AS rows_count,COUNT(DISTINCT ID) AS distinct_original_ids,
 SUM(CAST(DATA AS CHAR) LIKE '0000-%' OR CAST(DATA AS CHAR) LIKE '%-00-%'
     OR CAST(DATA AS CHAR) LIKE '%-00') AS zero_component_dates
FROM estat;
-- Expected postflight: same row count, same full-data fingerprint and metadata,
-- including widened DNI/SITUACIO, comments and AUTO_INCREMENT; ENGINE=InnoDB.
-- This SELECT summary alone does not replace the runner's SHA/readback proof.
