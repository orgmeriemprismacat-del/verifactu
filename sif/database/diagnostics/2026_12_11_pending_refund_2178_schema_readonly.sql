-- #2178: read-only schema inventory. Execute manually on authorized sif_dev only.
-- No data rows, PII, DDL, transactions, locks or changes. Verify selected database.
SELECT DATABASE() AS selected_database;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
AND (TABLE_NAME IN ('enrollment_fund_movement','enrollment_fund_movement_provenance',
'enrollment_payment_flow_lock','payment_transaction','payment_allocation','payment_external_receipt_claim',
'factura','factura_linia','factura_rectificacio','sif_audit_event','enrollment_cancellation_case',
'course_change_event','uc090_family_payer_lot_reservation','refund_pending')
OR TABLE_NAME LIKE '%refund%' OR TABLE_NAME LIKE '%reservation%')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
AND TABLE_NAME IN ('enrollment_fund_movement','enrollment_fund_movement_provenance',
'enrollment_payment_flow_lock','payment_transaction','payment_allocation',
'uc090_family_payer_lot_reservation','refund_pending')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
AND TABLE_NAME IN ('enrollment_fund_movement','enrollment_fund_movement_provenance',
'enrollment_payment_flow_lock','payment_external_receipt_claim','uc090_family_payer_lot_reservation','refund_pending')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
