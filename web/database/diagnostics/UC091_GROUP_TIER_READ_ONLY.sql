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
