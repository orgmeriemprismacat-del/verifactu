-- INTRA_DEV: Facturació > Gestió de pagaments > Anul·lar enllaç de pagament
-- Menu + ACL values use the existing apartats/rols model and admin UI.
-- Idempotent: reruns NEVER overwrite subsequent role selections.
-- No CREATE ROUTINE, ALTER, triggers or schema change. Back up apartats first.
-- Deploy the matching PHP to INTRA-DEV and SIF-DEV BEFORE this migration.
USE intra_dev;

-- PRE-FLIGHT: no DML is performed unless these invariants all hold.
SET @fact_group_url := '/facturacio/gestio-pagaments/';
SET @fact_leaf_url := '/facturacio-sif-bloquejar-enllac.php';
SET @fact_parent_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY '/facturacio/'
);
SET @fact_parent_id := (
  SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats
  WHERE BINARY URL=BINARY '/facturacio/'
);
SET @fact_parent_level := (SELECT NIVELL FROM apartats WHERE ID=@fact_parent_id);
SET @fact_admin_count := (SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='ADMINISTRADOR');
SET @fact_finance_count := (SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='FACTURACIÓ');
SET @fact_super_count := (SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='SUPERADMIN');
SET @fact_admin_id := (SELECT MIN(ID) FROM rols WHERE UPPER(ROL)='ADMINISTRADOR');
SET @fact_finance_id := (SELECT MIN(ID) FROM rols WHERE UPPER(ROL)='FACTURACIÓ');
SET @fact_super_id := (SELECT MIN(ID) FROM rols WHERE UPPER(ROL)='SUPERADMIN');
SET @fact_initial_acl := CONCAT(@fact_admin_id, '|', @fact_finance_id,
  IF(@fact_super_id IS NULL,'',CONCAT('|',@fact_super_id)));
SET @fact_group_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @fact_group_url
);
SET @fact_group_existing_id := (
  SELECT MIN(ID) FROM apartats WHERE BINARY URL=BINARY @fact_group_url
);
SET @fact_leaf_count := (
  SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @fact_leaf_url
);
SET @fact_preflight_ok := IF(
  DATABASE()='intra_dev'
  AND @fact_parent_count=1 AND @fact_parent_level BETWEEN 1 AND 5
  AND @fact_admin_count=1 AND @fact_finance_count=1 AND @fact_super_count <= 1
  AND CHAR_LENGTH(@fact_initial_acl) <= 20
  AND @fact_group_count IN (0,1)
  AND @fact_leaf_count IN (0,1)
  AND (@fact_group_count=0 OR
       (SELECT COUNT(*) FROM apartats WHERE ID=@fact_group_existing_id
         AND ID_NIVELL_PARE=@fact_parent_id
         AND NIVELL=@fact_parent_level+1 AND NOM='Gestió de pagaments')=1)
  AND (@fact_leaf_count=0 OR
       (@fact_group_count=1 AND
        (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @fact_leaf_url
          AND NOM='Anul·lar enllaç de pagament'
          AND ID_NIVELL_PARE=@fact_group_existing_id
          AND NIVELL=@fact_parent_level+2)=1)),
  1,0
);
SELECT DATABASE() AS db_activa, @fact_preflight_ok AS preflight_ok,
       @fact_parent_id AS facturacio_id, @fact_initial_acl AS rols_inicials,
       @fact_group_count AS grup_existent, @fact_leaf_count AS pantalla_existent;

-- REQUIRE preflight_ok=1. A failed preflight results in zero inserts.
START TRANSACTION;
INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
   ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">payments</i>','Gestió de pagaments',
       @fact_parent_level+1,@fact_group_url,@fact_parent_id,
       @fact_initial_acl,'','',20,CURRENT_TIMESTAMP
WHERE @fact_preflight_ok=1
  AND NOT EXISTS (
    SELECT 1 FROM apartats WHERE BINARY URL=BINARY @fact_group_url
  );

SET @fact_group_id := (
  SELECT MIN(ID) FROM apartats WHERE BINARY URL=BINARY @fact_group_url
);
SET @fact_group_valid := IF(
  (SELECT COUNT(*) FROM apartats
   WHERE BINARY URL=BINARY @fact_group_url
     AND ID_NIVELL_PARE=@fact_parent_id
     AND NIVELL=@fact_parent_level+1
     AND NOM='Gestió de pagaments')=1,1,0
);

INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,
   ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">link_off</i>',
       'Anul·lar enllaç de pagament',@fact_parent_level+2,
       @fact_leaf_url,@fact_group_id,
       @fact_initial_acl,@fact_initial_acl,'',1,CURRENT_TIMESTAMP
WHERE @fact_preflight_ok=1 AND @fact_group_valid=1
  AND NOT EXISTS (
    SELECT 1 FROM apartats WHERE BINARY URL=BINARY @fact_leaf_url
  );
COMMIT;

-- POST-FLIGHT: must return exactly 3 rows, correct parent IDs and ACLs.
-- To grant/revoke later, use existing INTRA DEV "Gestionar accessos":
-- set ROLS_VISUALITZAR and ROLS_EDITAR on the LEAF. Parent visibility
-- must be granted too to make the submenu visible to a new role.
SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,
       ROLS_VISUALITZAR,ROLS_EDITAR,ORDRE
FROM apartats
WHERE BINARY URL IN (
  BINARY '/facturacio/',
  BINARY '/facturacio/gestio-pagaments/',
  BINARY '/facturacio-sif-bloquejar-enllac.php'
)
ORDER BY NIVELL,ORDRE,ID;
