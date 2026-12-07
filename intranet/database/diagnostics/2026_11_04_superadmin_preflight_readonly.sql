-- Intranet DEV, SELECT only. Run in intra_dev before the provisioning migration.
-- Reveals role IDs and current ACLs but never changes any table.
SELECT DATABASE() AS database_selected;
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'intra_dev'
  AND TABLE_NAME IN ('rols', 'usuaris', 'apartats')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'intra_dev'
  AND (TABLE_NAME = 'apartats'
       AND COLUMN_NAME IN ('ROLS_VISUALITZAR','ROLS_EDITAR','ROLS_ENVIAR_MSG')
    OR TABLE_NAME = 'usuaris' AND COLUMN_NAME = 'ROLS')
ORDER BY TABLE_NAME, COLUMN_NAME;
SELECT ID, ROL FROM rols ORDER BY ID;
SELECT ID, USUARI, ROLS,
       CASE WHEN PASSWORD IS NULL OR PASSWORD = '' THEN 0 ELSE 1 END AS HAS_CREDENTIAL
FROM usuaris
WHERE LOWER(USUARI) IN ('77922662','meriem_developer')
ORDER BY USUARI;
-- Both identities must match the existing verified DEV primary keys.
-- Expected EXACTLY 2; never expose PASSWORD values.
SELECT COUNT(*) AS num_owners_expected_ids
FROM usuaris
WHERE (ID = 1 AND BINARY USUARI = BINARY '77922662')
   OR (ID = 17 AND BINARY USUARI = BINARY 'meriem_developer');

SELECT COUNT(*) AS num_apartats,
       MAX(CHAR_LENGTH(ROLS_VISUALITZAR)) AS max_rols_visualitzar,
       MAX(CHAR_LENGTH(ROLS_EDITAR)) AS max_rols_editar,
       MAX(CHAR_LENGTH(ROLS_ENVIAR_MSG)) AS max_rols_enviar
FROM apartats;
SELECT ID, NOM, URL, ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats
WHERE URL = '/gestionar-accessos.php';
-- If a SUPERADMIN role already exists, this must show NO other users:
SELECT USUARI, ROLS FROM usuaris
WHERE FIND_IN_SET(
  CAST((SELECT ID FROM rols WHERE UPPER(ROL)='SUPERADMIN' LIMIT 1) AS CHAR),
  REPLACE(COALESCE(ROLS,''), '|', ',')
) > 0
ORDER BY USUARI;
