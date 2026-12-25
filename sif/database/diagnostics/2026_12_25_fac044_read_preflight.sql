-- Read-only PAY-DEV. Select sif_dev first; do not run migrations at information_schema/intra_dev.
SELECT DATABASE() AS selected_database;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='sif_dev' AND DATABASE()='sif_dev'
AND TABLE_NAME IN ('internal_api_request','pending_refund_case','pending_refund_access',
'pending_refund_lot','pending_refund_event','pending_refund_settlement')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev' AND DATABASE()='sif_dev'
AND TABLE_NAME IN ('internal_api_request','pending_refund_case','pending_refund_access',
'pending_refund_lot','pending_refund_event','pending_refund_settlement')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
