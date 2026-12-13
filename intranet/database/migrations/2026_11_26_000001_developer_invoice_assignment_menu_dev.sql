-- DEV only. Apply manually after backup and verified catalog/parent. No financial DML.
USE intra_dev;
SET @route := '/developer/assignar-factura-inscripcions/';
SET @role_count := (SELECT COUNT(*) FROM rols WHERE UPPER(TRIM(ROL))='DEVELOPER');
SET @role_id := (SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM rols WHERE UPPER(TRIM(ROL))='DEVELOPER');
SET @parent := (SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats WHERE LOWER(TRIM(NOM))='developer');
SET @level := (SELECT NIVELL FROM apartats WHERE ID=@parent);
SET @ok := IF(DATABASE()='intra_dev' AND @role_count=1 AND @role_id>0
 AND @parent IS NOT NULL AND @level BETWEEN 1 AND 5
 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME IN ('apartats','rols') AND ENGINE='InnoDB')=2
 AND (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @route)=0,1,0);
SELECT @ok AS preflight_ok,@role_id AS developer_role_id,@parent AS developer_parent_id;
START TRANSACTION;
INSERT INTO apartats (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">link</i>','Assignar factura a inscripcions',@level+1,@route,@parent,
 CAST(@role_id AS CHAR),CAST(@role_id AS CHAR),'',90,CURRENT_TIMESTAMP
WHERE @ok=1 AND NOT EXISTS (SELECT 1 FROM apartats WHERE BINARY URL=BINARY @route);
COMMIT;
SELECT ID,NOM,URL,ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY @route;
-- No role grants. Existing rows are not changed. Missing DEVELOPER role is a blocker.
