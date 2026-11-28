-- UC-017: proposed DEV menu under Facturació; no initial role grants.
-- Run only after approval and backup of apartats, matching application deployment.
-- Existing ACLs and existing menu rows are never overwritten.
USE intra_dev;
SET @gift_route := '/regals-gestio.php';
SET @gift_parent := (SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats WHERE BINARY URL=BINARY '/facturacio/');
SET @gift_level := (SELECT NIVELL FROM apartats WHERE ID=@gift_parent);
SET @gift_count := (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @gift_route);
SET @gift_ok := IF(DATABASE()='intra_dev' AND
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='apartats' AND ENGINE='InnoDB')=1
  AND @gift_parent IS NOT NULL AND @gift_level BETWEEN 1 AND 5
  AND @gift_count IN (0,1)
  AND (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY '/regals/gestio/')=0
  AND (@gift_count=0 OR (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @gift_route AND ID_NIVELL_PARE=@gift_parent AND NIVELL=@gift_level+1 AND NOM='Gestió de regals')=1),1,0);
SELECT DATABASE() AS db_activa,@gift_ok AS preflight_ok,@gift_parent AS parent_id,@gift_count AS existing_count;
START TRANSACTION;
INSERT INTO apartats (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">card_giftcard</i>','Gestió de regals',@gift_level+1,@gift_route,@gift_parent,'','','',30,CURRENT_TIMESTAMP
WHERE @gift_ok=1 AND NOT EXISTS (SELECT 1 FROM apartats WHERE BINARY URL=BINARY @gift_route);
COMMIT;
SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY @gift_route;
-- Assign approved roles in Gestionar accessos, including parent VIEW where needed.
-- Coordinate SIF_GIFT_CARD_READ_ROLES and SIF_GIFT_CARD_RESEND_ROLES; flags stay OFF.
