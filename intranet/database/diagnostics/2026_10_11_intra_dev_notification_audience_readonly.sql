-- ONLY READ intra_dev. Check RBAC audience without exposing users.
SELECT DATABASE() AS connected_database;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris','intra_user_role','rols','usuaris');
SELECT r.ROL AS role_name, COUNT(DISTINCT ur.USUARI_ID) AS users_with_role
FROM intra_dev.rols r
LEFT JOIN intra_dev.intra_user_role ur ON ur.ROL_ID=r.ID
GROUP BY r.ID, r.ROL
ORDER BY r.ROL;
SELECT COUNT(*) AS notifications FROM intra_dev.notificacions;
SELECT COUNT(*) AS notification_recipients FROM intra_dev.notificacions_usuaris;
-- If audience roles have zero users, do NOT enable SIF notifications sync.
-- No changes to permissions or role grants are made.
