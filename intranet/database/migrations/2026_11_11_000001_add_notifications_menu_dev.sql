-- INTRA DEV only: add the notifications shortcut to the current apartats catalog.
-- STAGED / NOT EXECUTED. Never create the two notifications tables again.
-- Defaults to the existing SUPERADMIN role; additional access is configured
-- through the existing "Gestionar accessos" UI. Does not change existing ACLs.
-- First run the 2026_11_11 notification preflight and verify the results.
USE intra_dev;

SET @notif_route := '/notificacions.php';
SET @notif_super_count := (
  SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='SUPERADMIN'
);
SET @notif_super_id := (
  SELECT MIN(ID) FROM rols WHERE UPPER(ROL)='SUPERADMIN'
);
SET @notif_route_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @notif_route
);
SET @notif_preflight_ok := IF(
  DATABASE()='intra_dev'
  AND (SELECT COUNT(*) FROM information_schema.TABLES
       WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN (
         'apartats','rols','usuaris','notificacions','notificacions_usuaris'
       ))=5
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='notificacions'
         AND COLUMN_NAME='ORIGEN_UPDATED_AT')=1
  AND @notif_super_count=1 AND @notif_super_id > 0
  AND CHAR_LENGTH(CAST(@notif_super_id AS CHAR)) <= 20
  AND @notif_route_count IN (0,1)
  AND (@notif_route_count=0 OR
       (SELECT COUNT(*) FROM apartats
        WHERE BINARY URL=BINARY @notif_route
          AND ID_NIVELL_PARE=0 AND NIVELL=1 AND NOM='Notificacions')=1),
  1,0
);
SELECT DATABASE() AS base_seleccionada, @notif_preflight_ok AS preflight_ok,
       @notif_route_count AS notificacions_existents,
       @notif_super_id AS rol_superadmin;

-- If preflight_ok=0, stop: do not force the INSERT.
-- Conditional, rerunnable, and does not overwrite existing permissions.
INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
   ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">notifications</i>',
       'Notificacions',1,@notif_route,0,
       CAST(@notif_super_id AS CHAR),'','',99,CURRENT_TIMESTAMP
WHERE @notif_preflight_ok=1
  AND NOT EXISTS (
    SELECT 1 FROM apartats WHERE BINARY URL=BINARY @notif_route
  );

SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,ROLS_VISUALITZAR,
       ROLS_EDITAR,ROLS_ENVIAR_MSG
FROM apartats WHERE BINARY URL=BINARY @notif_route;

-- This inserts only a menu record. It does NOT activate INTRA_NOTIFICACIONS_ENABLED,
-- SIF synchronization, error publishers, email, or any production capability.
