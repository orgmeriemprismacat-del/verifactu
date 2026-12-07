-- INTRA_DEV · Role parity for notifications, READ ONLY (2026-11-11).
-- Compare legacy session/menu roles (usuaris.ROLS) against the normalized table.
-- No personal names, credentials, emails or notification payloads are returned.
SELECT DATABASE() AS db_activa, VERSION() AS mysql_version;

SELECT r.ID AS role_id, r.ROL AS role_name,
  (SELECT COUNT(*)
   FROM intra_dev.usuaris u
   WHERE LOCATE(CONCAT('|', CAST(r.ID AS CHAR), '|'),
                CONCAT('|', COALESCE(u.ROLS,''), '|')) > 0
  ) AS users_legacy_session,
  (SELECT COUNT(DISTINCT ur.USUARI_ID)
   FROM intra_dev.intra_user_role ur WHERE ur.ROL_ID=r.ID
  ) AS users_normalized
FROM intra_dev.rols r
WHERE r.ROL IN ('Meriem','Developer','SUPERADMIN',
                'Administrador','Facturació','Gestió','Secretaria')
ORDER BY r.ROL;

SELECT a.ID, a.NOM, a.URL, a.ROLS_VISUALITZAR, a.ROLS_EDITAR
FROM intra_dev.apartats a
WHERE a.URL COLLATE utf8mb4_bin
  = CONVERT('/notificacions/' USING utf8mb4) COLLATE utf8mb4_bin;

-- GO gate: choose only a role that exists (one row), is not among the
-- suppressed sidebar numeric IDs (10,11,12,72), and has at least one
-- user_legacy_session; normalize later in a separate controlled project.
