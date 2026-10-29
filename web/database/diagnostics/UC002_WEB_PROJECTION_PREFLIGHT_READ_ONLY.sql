-- UC-002 / WEB (not INTRANET) read-only schema inspection.
-- Run with phpMyAdmin against web_dev (or isolated WEB TEST), NEVER gestio PROD.
-- No writes, no assignment of an IDPAG, no payment update and no SQL migrations.
SELECT DATABASE() AS actual_schema, VERSION() AS mysql_version,
       @@transaction_isolation AS transaction_isolation;

SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions';

SELECT COLUMN_NAME,COLUMN_TYPE,DATA_TYPE,IS_NULLABLE,
       COLUMN_DEFAULT,COLUMN_KEY,CHARACTER_SET_NAME,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
  AND COLUMN_NAME IN ('ID','IDPAG','TIPUS_INSC','A_PAGAR','PAGAMENT',
                      'INSC CURS','DATA PAG')
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;

SELECT CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
ORDER BY CONSTRAINT_NAME;

-- Acceptance conditions:
-- * InnoDB; PK ID; IDPAG exists and remains stable under FOR UPDATE.
-- * PAGAMENT and A_PAGAR represent exact cents without lossy FLOAT/DOUBLE.
-- * DATA PAG supports NULL/empty handling and the explicit DATE/DATETIME
--   postcondition; inspect the real legacy type before accepting that contract.
-- * Different WEB reader/writer accounts with least privilege; DBA checks
--   SHOW GRANTS separately. A schema-only inspection is never release GO.
