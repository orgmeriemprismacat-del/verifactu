-- UC-002 / SIF (PAY) read-only schema and ledger-readiness inspection.
-- Run with phpMyAdmin against sif_dev (or an explicitly isolated TEST fixture).
-- NEVER treat rows from PROD or a passing structure query as a release GO.
-- NO DML, DDL, locks, invoices, payments, or mutable statements.
SELECT DATABASE() AS actual_schema, VERSION() AS mysql_version,
       @@transaction_isolation AS transaction_isolation;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('factura','factura_linia','fact_rels','payment_transaction',
                     'payment_allocation','enrollment_fund_movement',
                     'payment_external_receipt_claim')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
 AND (
   (TABLE_NAME='factura' AND COLUMN_NAME IN
      ('UUID_FACTURA','TOTAL','ESTAT_FACTURA','TIPUS_FACTURA','TIPUS_SERIE','ESTAT_COBRAMENT'))
 OR (TABLE_NAME='factura_linia' AND COLUMN_NAME IN
      ('ID','UUID_FACTURA','ORDRE','SOURCE_TYPE','SOURCE_ID','TOTAL'))
 OR (TABLE_NAME='fact_rels' AND COLUMN_NAME IN
      ('UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','RELATION_TYPE'))
 OR (TABLE_NAME='payment_transaction' AND COLUMN_NAME IN
      ('UUID_PAYMENT','IDEMPOTENCY_KEY','IMPORT','TIPUS_MOVIMENT','ESTAT',
       'SOURCE_CHANNEL','DATA_MOVIMENT','METODE','REFERENCIA_BANCARIA','BANK_NAME','IDPAG'))
 OR (TABLE_NAME='payment_allocation' AND COLUMN_NAME IN
      ('UUID_PAYMENT','UUID_FACTURA','IMPORT_ASSIGNAT','TIPUS_ASSIGNACIO'))
 OR (TABLE_NAME='payment_external_receipt_claim' AND COLUMN_NAME IN
      ('RECEIPT_KEY','RECEIPT_TYPE','RECEIPT_VALUE','UUID_PAYMENT'))
 OR (TABLE_NAME='enrollment_fund_movement' AND COLUMN_NAME IN
      ('ID','UUID_PAYMENT','UUID_FACTURA','ID_FACTURA_LINIA','ID_INSC_ORIGEN',
       'ID_INSC_DESTI','MOVEMENT_TYPE','IMPORT','CURRENCY'))
 )
ORDER BY TABLE_NAME,ORDINAL_POSITION;

SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('factura','factura_linia','fact_rels',
                     'payment_transaction','payment_allocation','enrollment_fund_movement',
                     'payment_external_receipt_claim')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('factura','factura_linia','fact_rels',
                    'payment_transaction','payment_allocation','enrollment_fund_movement',
                     'payment_external_receipt_claim')
ORDER BY TABLE_NAME,CONSTRAINT_NAME;

-- Verify an InnoDB transactionally consistent snapshot, unique UUID_PAYMENT,
-- unique idempotency key, unique external RECEIPT_KEY, an index supporting
-- receipt-alias lookup by UUID_PAYMENT, exact DECIMAL scales, and fund links
-- with the responsible DBA. No payment rows are exported by this preflight.
