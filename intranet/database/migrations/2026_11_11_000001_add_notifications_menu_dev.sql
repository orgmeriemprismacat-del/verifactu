-- INTRA DEV ONLY. NOT EXECUTED.
-- Notificacions is a clean apartat URL (Intranet dispatcher), NOT a PHP page.
-- Access uses existing numeric roles from rols/usuaris.ROLS/apartats.
-- Keep SMTP delivery and SIF incidents unchanged. NEVER recreate notification tables.
USE intra_dev;

-- Initial DEV audience is the existing Meriem role (one normalized member in
-- the 11/11 read-only report). This does NOT infer a numeric ID or grant a
-- new role. The actual usuaris.ROLS membership must be confirmed by preflight.
-- Change this name to another already-existing authorized role if preferred.
SET @notif_route := CONVERT('/notificacions/' USING utf8mb4) COLLATE utf8mb4_bin;
SET @notif_initial_role_name := 'Meriem';
SET @notif_role_count := (SELECT COUNT(*) FROM rols WHERE ROL = @notif_initial_role_name);
SET @notif_role_id := (
  SELECT MIN(ID) FROM rols WHERE ROL = @notif_initial_role_name
);
SET @notif_legacy_members := (
  SELECT COUNT(*)
  FROM usuaris u
  WHERE LOCATE(CONCAT('|', CAST(@notif_role_id AS CHAR), '|'),
               CONCAT('|', COALESCE(u.ROLS,''), '|')) > 0
);
SET @notif_route_count := (
  SELECT COUNT(*) FROM apartats WHERE URL COLLATE utf8mb4_bin = @notif_route
);
SET @notif_existing_id := (
  SELECT MIN(ID) FROM apartats WHERE URL COLLATE utf8mb4_bin = @notif_route
);
SET @notif_preflight_ok := IF(
  DATABASE()='intra_dev'
  AND (SELECT COUNT(*) FROM information_schema.TABLES
       WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN (
         'apartats','rols','usuaris','notificacions','notificacions_usuaris'
       ) AND ENGINE='InnoDB')=5
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='notificacions'
         AND COLUMN_NAME='ORIGEN_UPDATED_AT')=1
  AND @notif_role_count=1 AND @notif_role_id > 0
  AND @notif_role_id NOT IN (10,11,12,72)
  AND @notif_legacy_members BETWEEN 1 AND 100
  AND CHAR_LENGTH(CAST(@notif_role_id AS CHAR)) BETWEEN 1 AND 20
  AND @notif_route_count IN (0,1)
  AND (@notif_route_count=0 OR
       (SELECT COUNT(*) FROM apartats
        WHERE URL COLLATE utf8mb4_bin = @notif_route
          AND ID_NIVELL_PARE=0 AND NIVELL=1 AND NOM='Notificacions')=1),
  1,0
);
SELECT DATABASE() AS db_activa, @notif_preflight_ok AS preflight_ok,
       @notif_route_count AS apartat_existent,
       @notif_initial_role_name AS rol_inicial,
       @notif_role_id AS id_rol_validat,
       @notif_legacy_members AS usuaris_amb_aquest_rol;

-- If preflight_ok=0, STOP: do not change ACL or force an INSERT.
-- Never overwrite a pre-existing apartat or its permissions.
INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
   ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">notifications</i>',
       'Notificacions',1,@notif_route,0,
       CAST(@notif_role_id AS CHAR),'','',99,CURRENT_TIMESTAMP
WHERE @notif_preflight_ok=1
  AND NOT EXISTS (
    SELECT 1 FROM apartats
    WHERE URL COLLATE utf8mb4_bin = @notif_route
  );

-- Access/visibility can be changed later with the current "Gestionar accessos".
-- ROLS_EDITAR deliberately starts EMPTY: manual SIF sync is privileged.
SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,
       ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG
FROM apartats WHERE URL COLLATE utf8mb4_bin = @notif_route;
