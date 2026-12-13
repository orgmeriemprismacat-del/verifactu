-- Executar a intra_dev després del FTP selectiu. Backup apartats. Idempotent.
USE intra_dev;
SET @presence_route := '/developer/registre-accessos/';
SET @presence_parent_count := (SELECT COUNT(*) FROM apartats WHERE NIVELL BETWEEN 1 AND 6
    AND (LOWER(TRIM(NOM)) IN ('developer','devolper') OR URL IN ('/developer/','/devolper/')));
SET @presence_parent := (SELECT IF(COUNT(*)=1,MIN(ID),NULL) FROM apartats WHERE NIVELL BETWEEN 1 AND 6
    AND (LOWER(TRIM(NOM)) IN ('developer','devolper') OR URL IN ('/developer/','/devolper/')));
SET @presence_level := (SELECT NIVELL FROM apartats WHERE ID=@presence_parent);
SET @presence_admin_count := (SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='SUPERADMIN');
SET @presence_admin := (SELECT MIN(ID) FROM rols WHERE UPPER(ROL)='SUPERADMIN');
SET @presence_existing := (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @presence_route);
SET @presence_ok := IF(DATABASE()='intra_dev' AND @presence_parent_count=1
    AND @presence_level BETWEEN 1 AND 6 AND @presence_admin_count=1
    AND @presence_admin>0 AND CHAR_LENGTH(CAST(@presence_admin AS CHAR))<=20
    AND (SELECT COUNT(*) FROM apartats WHERE ID=@presence_parent
         AND FIND_IN_SET(CAST(@presence_admin AS CHAR),REPLACE(ROLS_VISUALITZAR,'|',','))>0)=1
    AND (@presence_existing=0 OR (@presence_existing=1 AND
         (SELECT COUNT(*) FROM apartats WHERE BINARY URL=BINARY @presence_route
          AND ID_NIVELL_PARE=@presence_parent AND NIVELL=@presence_level+1 AND NOM='Registre d''accessos')=1)),1,0);
SELECT @presence_ok AS preflight_ok,@presence_parent AS developer_id,@presence_admin AS initial_read_role,@presence_existing AS existing_rows;
START TRANSACTION;
INSERT INTO apartats (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT '<i class="material-icons">history</i>','Registre d''accessos',@presence_level+1,@presence_route,@presence_parent,
       CAST(@presence_admin AS CHAR),'','',30,CURRENT_TIMESTAMP
WHERE @presence_ok=1 AND NOT EXISTS(SELECT 1 FROM apartats WHERE BINARY URL=BINARY @presence_route);
COMMIT;
SELECT ID,NOM,URL,NIVELL,ID_NIVELL_PARE,ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG
FROM apartats WHERE ID=@presence_parent OR BINARY URL=BINARY @presence_route;
-- preflight_ok=1, exactament un fill; reruns preserven ACL posterior.
