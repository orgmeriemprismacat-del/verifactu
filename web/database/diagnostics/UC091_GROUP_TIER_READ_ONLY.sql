-- UC-091 | ONLY READ-ONLY diagnostics for authorized WEB environment.
-- Do not execute in production without separate operational authorization.
-- Schema, engine and tariff correctness are NOT inferred from this SQL file.
-- Run the statements on the authoritative WEB database, not SIF or INTRANET.

SELECT TABLE_SCHEMA, TABLE_NAME, ENGINE
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME IN ('curs','preu','descomptes_grup','inscripcions')
 ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND (
     (TABLE_NAME = 'curs' AND COLUMN_NAME IN ('CURS','ANY','MES','ID_PREU'))
     OR (TABLE_NAME = 'preu' AND COLUMN_NAME IN ('ID','IMPORT','DATAI','DATAF'))
     OR (TABLE_NAME = 'descomptes_grup'
         AND COLUMN_NAME IN ('ID_PREU','NUM_ALUMN_MIN','NUM_ALUMN_MAX','PREU','DATAI','DATAF'))
     OR (TABLE_NAME = 'inscripcions'
         AND COLUMN_NAME IN ('ID','IDPAG','TIPUS_INSC','A_PAGAR','PAGAMENT'))
   )
 ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Inspect active and past tariff windows; no values are changed.
SELECT ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX, PREU, DATAI, DATAF
  FROM descomptes_grup
 ORDER BY ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX, DATAI
 LIMIT 200;

-- Spot overlapping identical participant brackets / effective windows.
-- This is a diagnostic signal only, not a proof of all ambiguous overlaps.
SELECT ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX, COUNT(*) AS versions
  FROM descomptes_grup
 GROUP BY ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX
HAVING COUNT(*) > 1
 ORDER BY ID_PREU, NUM_ALUMN_MIN
 LIMIT 100;

-- Disallow false READY claims until the physical DB transaction and
-- tariff/version reads are tested with actual data and concurrency.

-- Quote custody availability: metadata-only, safe even when DDL was not applied.
SELECT TABLE_NAME, ENGINE
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME IN ('group_enrollment_attempts','uc091_group_quote_snapshot')
 ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'uc091_group_quote_snapshot'
 ORDER BY ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME IN ('uc091_group_quote_snapshot','descomptes_grup')
 ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- No SELECT on the quote table itself until the prepared DDL has been
-- reviewed, explicitly authorized and applied in the chosen WEB environment.

-- UC-091 transaction preflight compatibility (MySQL 8.0.16+).
-- Read only. The following queries do not start a business transaction
-- and do NOT demonstrate that the application-owned WEB transaction is active.

SELECT NAME, ENABLED
  FROM performance_schema.setup_instruments
 WHERE NAME = 'transaction';

SELECT NAME, ENABLED
  FROM performance_schema.setup_consumers
 WHERE NAME = 'events_transactions_current';

SELECT STATE, ISOLATION_LEVEL
  FROM performance_schema.events_transactions_current
 WHERE THREAD_ID = PS_CURRENT_THREAD_ID();

-- IMPORTANT: A correct transactional assertion must be executed inside
-- the actual authorized enrollment transaction and show STATE='ACTIVE' and
-- ISOLATION_LEVEL='REPEATABLE READ'. Absent rows, missing privileges or
-- instrumentation must block the UC-091 quote writer, never bypass it.

-- UC-091 preflight: identify indexes whose LEADING column is ID_PREU.
-- This is only a candidate for efficient range locking, NOT proof that
-- MySQL chooses it under the production query or avoids every phantom.
SELECT INDEX_NAME,
       MAX(CASE WHEN SEQ_IN_INDEX = 1 THEN COLUMN_NAME END) AS leading_column,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columns_in_order,
       MAX(INDEX_TYPE) AS index_type
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'descomptes_grup'
 GROUP BY INDEX_NAME
HAVING leading_column = 'ID_PREU'
 ORDER BY INDEX_NAME;

-- After the new schema is deliberately applied, verify that both audit
-- fields exist and are required. The digest is not a fiscal consent record.
SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'uc091_group_quote_snapshot'
   AND COLUMN_NAME IN ('ACCEPTANCE_TOKEN_SHA256', 'ACCEPTANCE_VERIFIED_AT')
 ORDER BY COLUMN_NAME;

-- Before authorizing the first live payment: EXPLAIN the EXACT bound
-- tariff query with representative ID_PREU, inspect key/range, then test
-- concurrent tariff INSERT/UPDATE in a second connection. No synthetic
-- EXPLAIN or the presence of an index can replace a concurrent MySQL test.

-- UC-091 / UC-118 edition identity compatibility (read only).
-- WEB UC-118 accepts MES as a 1-2 character ASCII-alphanumeric edition,
-- not only a 01..12 calendar month. Inspect actual edition identifiers.
SELECT CAST(MES AS CHAR) AS edition_code, COUNT(*) AS edition_rows
  FROM curs
 GROUP BY CAST(MES AS CHAR)
 ORDER BY edition_code
 LIMIT 100;

-- Discover editions that do not match the shared application boundary.
-- Do not rewrite existing MES values as a migration side effect.
SELECT CURS, `ANY`, MES
  FROM curs
 WHERE MES IS NULL OR CAST(MES AS CHAR) NOT REGEXP '^[A-Za-z0-9]{1,2}$'
 LIMIT 100;

-- Course calendar dates and PRICE validity remain separate concerns:
-- an alphanumeric MES does not authorize a course that is unpublished,
-- closed or has an expired base price/tier at the server's DB clock.
