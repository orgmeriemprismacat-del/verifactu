-- WEB-DEV / UC-015 PACK / UC-107 -- diagnosis of HTTP 409.
-- READ ONLY; no insert/update/delete/DDL; no document, email, IDPAG,
-- request token, request hash or receipt contents are exposed.
-- Explicit schema 'web_dev': works even when phpMyAdmin selects
-- information_schema. Do not use in production without adapting the scope.

-- 01. Required tables, including missing ones, with their storage engine.
SELECT required.table_name AS required_table,
       COALESCE(actual.ENGINE, 'ABSENT') AS storage_engine,
       CASE WHEN actual.TABLE_NAME IS NULL THEN 'ABSENT'
            WHEN UPPER(actual.ENGINE) <> 'INNODB' THEN 'INCOMPATIBLE_ENGINE'
            ELSE 'OK' END AS inspection_result
FROM (
    SELECT 'inscripcions' AS table_name
    UNION ALL SELECT 'uc107_enrollment_receipt'
    UNION ALL SELECT 'idpag_sequence'
) AS required
LEFT JOIN information_schema.TABLES AS actual
  ON actual.TABLE_SCHEMA = 'web_dev'
 AND actual.TABLE_NAME = required.table_name
ORDER BY required.table_name;

-- 02. Relevant column shape only; if tables are absent they return no rows.
SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE,
       c.IS_NULLABLE, c.EXTRA
FROM information_schema.COLUMNS AS c
WHERE c.TABLE_SCHEMA = 'web_dev'
  AND (
    (c.TABLE_NAME = 'inscripcions'
      AND c.COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'))
    OR
    (c.TABLE_NAME = 'uc107_enrollment_receipt'
      AND c.COLUMN_NAME IN ('REQUEST_HASH','ACADEMIC_KEY','PAYLOAD_HASH',
         'CHANNEL','STATUS','IDPAG','ID_INSC'))
    OR
    (c.TABLE_NAME = 'idpag_sequence'
      AND c.COLUMN_NAME IN ('ID','LAST_IDPAG'))
  )
ORDER BY c.TABLE_NAME,c.ORDINAL_POSITION;

-- 03. Read index metadata; no personal data returned.
SELECT s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE,
       s.SEQ_IN_INDEX, s.COLUMN_NAME
FROM information_schema.STATISTICS AS s
WHERE s.TABLE_SCHEMA = 'web_dev'
  AND s.TABLE_NAME IN ('idpag_sequence','uc107_enrollment_receipt')
ORDER BY s.TABLE_NAME,s.INDEX_NAME,s.SEQ_IN_INDEX;

-- 04. ONLY IF the first query shows idpag_sequence exists with InnoDB:
-- SELECT EXISTS(
--   SELECT 1 FROM web_dev.idpag_sequence WHERE ID=1
-- ) AS idpag_sequence_initialized;
--
-- ONLY IF uc107_enrollment_receipt exists with correct structure:
-- SELECT CHANNEL, STATUS, COUNT(*) AS total
-- FROM web_dev.uc107_enrollment_receipt
-- GROUP BY CHANNEL, STATUS;
--
-- Do not print/share private receipts, academic lock keys, IDPAGs,
-- request hashes, student IDs or tokens. STARTED or ID_RESERVED
-- claims need reconciliation, NOT automatic deletion/reset.
--
-- If metadata is healthy: inspect hosting PHP error_log for
-- 'UC107_PACK_REVIEW_REQUIRED' at the attempt time and inspect
-- the original exception safely with an allowlisted diagnostic marker.
-- A 409 is NOT permission to resubmit with a new requestId.
