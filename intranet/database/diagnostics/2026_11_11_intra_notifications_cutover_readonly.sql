-- INTRA DEV notifications: READ ONLY preflight before enabling any feature flags.
-- No recipient names, emails, fiscal details or notification payloads are selected.
SELECT DATABASE() AS db_activa, VERSION() AS mysql_version;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('apartats','rols','usuaris','intra_user_role',
                     'notificacions','notificacions_usuaris')
ORDER BY TABLE_NAME;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME='notificacions'
  AND COLUMN_NAME IN ('ID','ORIGEN_SISTEMA','ID_EVENT_ORIGEN',
                      'ORIGEN_UPDATED_AT','OCCURRED_AT','UPDATED_AT')
ORDER BY ORDINAL_POSITION;

SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS index_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

SELECT COUNT(*) AS notification_rows FROM intra_dev.notificacions;
SELECT COUNT(*) AS recipient_rows FROM intra_dev.notificacions_usuaris;
SELECT COUNT(*) AS sif_notifications_missing_source_version
FROM intra_dev.notificacions
WHERE ORIGEN_SISTEMA='SIF' AND ORIGEN_UPDATED_AT IS NULL;

-- Current menu ACL without exposing names or recipient IDs.
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE,
       ROLS_VISUALITZAR, ROLS_EDITAR
FROM intra_dev.apartats
WHERE BINARY URL=BINARY '/notificacions.php';

SELECT ROL AS role_name, COUNT(DISTINCT ur.USUARI_ID) AS users_with_role
FROM intra_dev.rols r
LEFT JOIN intra_dev.intra_user_role ur ON ur.ROL_ID=r.ID
GROUP BY r.ID,r.ROL
ORDER BY r.ROL;

-- The 2026-10-11 add_notifications_greenfield.sql file did not include
-- ORIGEN_UPDATED_AT, while the canonical service requires it. Do not re-run
-- a CREATE TABLE. If this column is absent, reconcile the existing schema
-- with a reviewed additive migration BEFORE activating publishers or sync.
-- A SQL PASS does not prove PHP 8.4, session, HMAC, HTTP or CSRF.
