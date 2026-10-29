-- SELECT ONLY. Select the intended schema in the client.
-- INTRA_DEV NEW TABLE CONSTRAINTS | READ ONLY | 2026-10-29
-- Current export shows no CHECK clauses; confirm physical MySQL first.
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('intra_apartat_permission','intra_role_permission',
                     'intra_sif_action_journal','notificacions')
ORDER BY TABLE_NAME,CONSTRAINT_NAME;
SELECT 'intra_apartat_permission' AS table_name, COUNT(*) AS invalid_rows
FROM intra_apartat_permission
WHERE PERMISSION NOT IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN')
UNION ALL SELECT 'intra_role_permission', COUNT(*)
FROM intra_role_permission
WHERE PERMISSION NOT IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN')
UNION ALL SELECT 'intra_sif_action_journal', COUNT(*)
FROM intra_sif_action_journal
WHERE STATUS NOT IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED')
UNION ALL SELECT 'notificacions_severitat', COUNT(*)
FROM notificacions
WHERE SEVERITAT NOT IN ('LOW','MEDIUM','HIGH','CRITICAL')
UNION ALL SELECT 'notificacions_accio', COUNT(*)
FROM notificacions
WHERE ACCIO_REQUERIDA NOT IN (0,1);
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notificacions'
  AND COLUMN_NAME IN ('ORIGEN_UPDATED_AT','SYNCED_AT','ESTAT_ORIGEN','ACCIO_REQUERIDA');
SELECT INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notificacions'
GROUP BY INDEX_NAME ORDER BY INDEX_NAME;
