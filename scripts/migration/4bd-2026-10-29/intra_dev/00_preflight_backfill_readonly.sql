-- PRE/POSTFLIGHT READ ONLY for the existing 17-table intra_dev (2026-10-28).
-- Current source intranet_prisma (2).sql and intra_dev (2).sql include NO INSERT rows.
-- Do not auto-create login identities, passwords, permission policies or actor mappings.
-- The obsolete apartats_, calendari_moduls and model_calendaris are not recreated.
USE `intra_dev`;
SELECT TABLE_NAME,ENGINE,TABLE_ROWS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;
SELECT 'usuaris' AS target, COUNT(*) AS rows_present FROM usuaris
UNION ALL SELECT 'rols',COUNT(*) FROM rols
UNION ALL SELECT 'apartats',COUNT(*) FROM apartats
UNION ALL SELECT 'funcionalitats',COUNT(*) FROM funcionalitats
UNION ALL SELECT 'intra_user_role',COUNT(*) FROM intra_user_role
UNION ALL SELECT 'intra_role_permission',COUNT(*) FROM intra_role_permission
UNION ALL SELECT 'intra_apartat_permission',COUNT(*) FROM intra_apartat_permission
UNION ALL SELECT 'intra_sif_action_journal',COUNT(*) FROM intra_sif_action_journal
UNION ALL SELECT 'notificacions',COUNT(*) FROM notificacions
UNION ALL SELECT 'notificacions_usuaris',COUNT(*) FROM notificacions_usuaris;
SELECT u.ID,u.USUARI,u.ROLS
FROM usuaris u
LEFT JOIN intra_user_role ur ON ur.USUARI_ID=u.ID
WHERE ur.USUARI_ID IS NULL
ORDER BY u.ID LIMIT 100;
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='motiu_canvi'
ORDER BY ORDINAL_POSITION;
-- INTRA cannot safely seed reference data without authoritative actual rows.
-- No financial/fiscal data should be materialized into Intranet.
