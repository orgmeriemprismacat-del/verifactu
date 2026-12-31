-- SELECT only. Execute separately with the corresponding existing PROD account.
-- A missing result is NOT proof that a table is absent: confirm current
-- database, account and metadata visibility in the hosting.
SELECT DATABASE() AS selected_schema, CURRENT_USER() AS account;

SELECT TABLE_SCHEMA,TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES
WHERE (TABLE_SCHEMA='web' AND TABLE_NAME IN
 ('prisma_web_origin','prisma_migration_v3','fact_rels','idpag_sequence',
  'uc107_enrollment_receipt','course_enrollment_attempt_journal'))
OR (TABLE_SCHEMA='factures' AND TABLE_NAME IN
 ('factura','historical_invoice_legacy_coverage','payment_transaction',
  'payment_allocation','redsys_payment_intent','prisma_migration_v3'))
ORDER BY TABLE_SCHEMA,TABLE_NAME;

SELECT TABLE_SCHEMA,TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE (TABLE_SCHEMA='web' AND TABLE_NAME IN
 ('prisma_web_origin','prisma_migration_v3','fact_rels','idpag_sequence',
  'uc107_enrollment_receipt','course_enrollment_attempt_journal'))
OR (TABLE_SCHEMA='factures' AND TABLE_NAME IN
 ('historical_invoice_legacy_coverage','factura','prisma_migration_v3'))
ORDER BY TABLE_SCHEMA,TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

SELECT TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,
 REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE (TABLE_SCHEMA='web' AND TABLE_NAME IN
 ('prisma_web_origin','fact_rels','idpag_sequence','uc107_enrollment_receipt',
  'course_enrollment_attempt_journal'))
OR (TABLE_SCHEMA='factures' AND TABLE_NAME='historical_invoice_legacy_coverage')
ORDER BY TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;

-- If present and accessible, inspect individually before any future change:
-- SHOW CREATE TABLE web.fact_rels;
-- SHOW CREATE TABLE factures.historical_invoice_legacy_coverage;
-- SELECT COUNT(*) AS coverage_rows FROM factures.historical_invoice_legacy_coverage;
-- SELECT COUNT(*) AS bridge_rows FROM web.fact_rels;
