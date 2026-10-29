-- 29/10/2026 - INTRA-DEV physical preflight | SELECT ONLY.
-- Compare against private source SHA 9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d
-- SQL source and private datasets must NOT be committed to GitHub.
SELECT DATABASE() AS connected_database, VERSION() AS mysql_version;
SELECT TABLE_SCHEMA, COUNT(*) AS base_tables FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE'
GROUP BY TABLE_SCHEMA;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME;
SELECT 'apartats' AS relation_name,COUNT(*) AS rows_present FROM intra_dev.apartats
UNION ALL SELECT 'codis_errors_intranet', COUNT(*) FROM intra_dev.codis_errors_intranet
UNION ALL SELECT 'entitats', COUNT(*) FROM intra_dev.entitats
UNION ALL SELECT 'entitats_resp', COUNT(*) FROM intra_dev.entitats_resp
UNION ALL SELECT 'funcionalitats', COUNT(*) FROM intra_dev.funcionalitats
UNION ALL SELECT 'motiu_canvi', COUNT(*) FROM intra_dev.motiu_canvi
UNION ALL SELECT 'params', COUNT(*) FROM intra_dev.params
UNION ALL SELECT 'pendents', COUNT(*) FROM intra_dev.pendents
UNION ALL SELECT 'rols', COUNT(*) FROM intra_dev.rols
UNION ALL SELECT 'usuaris', COUNT(*) FROM intra_dev.usuaris
UNION ALL SELECT 'xarxes_dates', COUNT(*) FROM intra_dev.xarxes_dates
UNION ALL SELECT 'intra_user_role', COUNT(*) FROM intra_dev.intra_user_role
UNION ALL SELECT 'intra_apartat_permission', COUNT(*) FROM intra_dev.intra_apartat_permission
UNION ALL SELECT 'intra_role_permission', COUNT(*) FROM intra_dev.intra_role_permission
UNION ALL SELECT 'intra_sif_action_journal', COUNT(*) FROM intra_dev.intra_sif_action_journal
UNION ALL SELECT 'notificacions', COUNT(*) FROM intra_dev.notificacions
UNION ALL SELECT 'notificacions_usuaris', COUNT(*) FROM intra_dev.notificacions_usuaris;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev'
AND TABLE_NAME IN ('rols','usuaris','apartats','funcionalitats','entitats',
                   'entitats_resp','params','pendents','motiu_canvi',
                   'intra_user_role','intra_apartat_permission','intra_role_permission')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
ORDER BY TABLE_NAME,CONSTRAINT_NAME;
-- STOP if any original target table has actual rows or schema drift; do not
-- apply the unmodified full-table seed, even if this export had zero INSERT.
