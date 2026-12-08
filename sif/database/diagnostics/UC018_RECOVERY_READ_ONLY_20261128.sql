-- #2042. DEV ONLY. Select sif_dev manually, SELECT-only account.
-- Inspect metadata first; if a table/column is missing, STOP before aggregate queries.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
 ('commercial_entitlement','commercial_operation','commercial_operation_party',
 'commercial_entitlement_event','payment_transaction','enrollment_fund_movement',
 'internal_api_request','sif_audit_event','course_change_event');
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
 AND TABLE_NAME IN ('commercial_entitlement','commercial_operation','commercial_operation_party',
 'commercial_entitlement_event','payment_transaction','enrollment_fund_movement',
 'internal_api_request','sif_audit_event','course_change_event')
 ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
 AND TABLE_NAME IN ('commercial_entitlement','commercial_operation','commercial_entitlement_event',
 'commercial_operation_party','payment_transaction','enrollment_fund_movement','internal_api_request','sif_audit_event')
 ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
-- Aggregate evidence; does not certify individual recovery or prove WEB linkage.
SELECT STATUS, COUNT(*) AS total FROM commercial_entitlement
 WHERE DATABASE() = 'sif_dev' AND ENTITLEMENT_TYPE = 'GIFT' GROUP BY STATUS;
SELECT COUNT(*) AS consumed_gifts,
 COALESCE(SUM(e.CONSUMED_AT IS NULL),0) AS missing_consumed_at,
 COALESCE(SUM(d.UUID_OPERATION IS NULL OR d.STATUS <> 'COMPLETED'),0) AS missing_or_incomplete_destination,
 COALESCE(SUM((SELECT COUNT(*) FROM commercial_entitlement_event ev
 WHERE ev.UUID_ENTITLEMENT=e.UUID_ENTITLEMENT AND ev.UUID_OPERATION=e.CONSUMED_UUID_OPERATION
 AND ev.ACTION='CONSUME' AND ev.RESULT='SUCCESS' AND ev.TO_STATUS='CONSUMED') <> 1),0) AS nonunique_consume_event
 FROM commercial_entitlement e LEFT JOIN commercial_operation d
 ON d.UUID_OPERATION=e.CONSUMED_UUID_OPERATION
 WHERE DATABASE()='sif_dev' AND e.ENTITLEMENT_TYPE='GIFT' AND e.STATUS='CONSUMED';
SELECT RESULT,COUNT(*) AS total FROM sif_audit_event
 WHERE DATABASE()='sif_dev' AND ACTION='GIFT_CONFIRMATION_RECOVERY' GROUP BY RESULT;
-- No audit payloads, actor IDs, tokens, UUIDs, verification references or codes.
