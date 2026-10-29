-- SIF_DEV · PRE-FLIGHT readonly. No structural or monetary mutations.
SELECT DATABASE() AS connected_database,VERSION() AS mysql_version;
SELECT COUNT(*) AS registered_migrations FROM sif_dev.sif_schema_migration;
SELECT 'invoice' AS entity, COUNT(*) AS records FROM sif_dev.factura
UNION ALL SELECT 'invoice_line',COUNT(*) FROM sif_dev.factura_linia
UNION ALL SELECT 'invoice_relation',COUNT(*) FROM sif_dev.fact_rels
UNION ALL SELECT 'payment',COUNT(*) FROM sif_dev.payment_transaction
UNION ALL SELECT 'allocation',COUNT(*) FROM sif_dev.payment_allocation
UNION ALL SELECT 'fiscal_queue',COUNT(*) FROM sif_dev.fiscal_queue;
SELECT ESTAT_FACTURA,ESTAT_AEAT,COUNT(*) AS total
FROM sif_dev.factura GROUP BY ESTAT_FACTURA,ESTAT_AEAT;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev' AND
 ((TABLE_NAME='aeat_submission_attempt' AND COLUMN_NAME='RELEASE_ID')
 OR (TABLE_NAME='enrollment_fund_movement' AND COLUMN_NAME IN ('SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'))
 OR (TABLE_NAME='notification_outbox' AND COLUMN_NAME IN ('CANCELLED_AT','CANCEL_REASON'))
 OR (TABLE_NAME='usoc_lifecycle_execution' AND COLUMN_NAME='ACTIVE_COURSE_CHANGE_KEY')
 OR (TABLE_NAME='usoc_validation_decision' AND COLUMN_NAME='ACTIVE_ID_INSC'))
ORDER BY TABLE_NAME,COLUMN_NAME;
-- Both must return zero rows before generated UNIQUE scopes:
SELECT ID_INSC,COUNT(*) AS duplicates FROM sif_dev.usoc_validation_decision
 WHERE STATE='REQUESTED' GROUP BY ID_INSC HAVING COUNT(*)>1;
SELECT ID_INSC,IDPAG,COUNT(*) AS duplicates FROM sif_dev.usoc_lifecycle_execution
 WHERE OPERATION='COURSE_CHANGE' AND STATE IN ('REQUESTED','REVIEW_REQUIRED')
 GROUP BY ID_INSC,IDPAG HAVING COUNT(*)>1;
-- UUID_EVENT-based canonical model; no ALTER to legacy UUID_CHANGE schema.
SELECT COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME='course_change_event'
 ORDER BY ORDINAL_POSITION;
SELECT COUNT(*) AS sif_invoice_missing_any_relation
FROM sif_dev.factura f LEFT JOIN sif_dev.fact_rels r
 ON r.UUID_FACTURA=f.UUID_FACTURA WHERE r.UUID_FACTURA IS NULL;
