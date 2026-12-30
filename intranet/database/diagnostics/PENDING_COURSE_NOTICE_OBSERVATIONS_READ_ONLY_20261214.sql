-- Read-only preflight; run as DBA on WEB DEV, not production.
SELECT DATABASE();
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME IN ('inscripcions','curs');
SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_OCTET_LENGTH, CHARACTER_SET_NAME
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='web_dev'
AND TABLE_NAME='inscripcions' AND COLUMN_NAME='OBSERVACIONS';
SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME IN ('inscripcions','curs')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
SELECT TRIGGER_NAME, EVENT_MANIPULATION FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA='web_dev' AND EVENT_OBJECT_TABLE='inscripcions';
-- Verify separately on intra_dev: exactly one canonical apartats URL, ROLS_EDITAR
-- present, no new duplicate ACL; reconcile route with the routing task.
