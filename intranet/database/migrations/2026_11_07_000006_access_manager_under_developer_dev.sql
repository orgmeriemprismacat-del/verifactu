-- INTRA_DEV · Moure «Gestionar accessos» dins l'apartat Developer existent.
-- Aquesta migració NO crea cap apartat, NO canvia rols, ACL ni contrasenyes.
-- Sense ALTER, information_schema, procediments ni triggers. Només DML.
-- EXECUTAR NOMÉS DESPRÉS de desplegar el codi compatible amb les 3 rutes.
-- Fer còpia de seguretat de la fila apartats.ID=125.
USE `intra_dev`;

-- L'ID de Developer es descobreix a la BD real (NO s'inventa).
-- Compatibilitat amb el nom antic «Devolper» del calendari existent.
SET @developer_matches := (
  SELECT COUNT(*) FROM apartats
  WHERE NIVELL BETWEEN 1 AND 6
    AND (LOWER(TRIM(NOM)) IN ('developer','devolper')
         OR URL IN ('/developer/', '/devolper/'))
);
SET @developer_id := (
  SELECT CASE WHEN COUNT(*) = 1 THEN MIN(ID) ELSE NULL END
  FROM apartats
  WHERE NIVELL BETWEEN 1 AND 6
    AND (LOWER(TRIM(NOM)) IN ('developer','devolper')
         OR URL IN ('/developer/', '/devolper/'))
);
SET @developer_nivell := (
  SELECT NIVELL FROM apartats WHERE ID = @developer_id LIMIT 1
);

-- Exigir que només hi hagi la fila protegida 125, amb ACL 78, i cap
-- segona fila amb una URL antiga o nova que pugui obrir el panell.
SET @developer_submenu_ok := IF(
  DATABASE() = 'intra_dev'
  AND (SELECT COUNT(*) FROM rols
       WHERE ID = 78 AND UPPER(ROL) = 'SUPERADMIN') = 1
  AND @developer_matches = 1
  AND @developer_id IS NOT NULL AND @developer_id <> 125
  AND @developer_nivell BETWEEN 1 AND 6
  AND (SELECT COUNT(*) FROM apartats
       WHERE ID = @developer_id
         AND FIND_IN_SET('78', REPLACE(ROLS_VISUALITZAR,'|',',')) > 0) = 1
  AND (SELECT COUNT(*) FROM apartats WHERE URL IN (
       '/gestionar-accessos.php',
       '/superadministracio/gestionar-accessos/',
       '/developer/gestionar-accessos/')) = 1
  AND (SELECT COUNT(*) FROM apartats
       WHERE ID = 125 AND NOM IN ('Superadministració','Gestionar accessos')
         AND URL IN ('/gestionar-accessos.php',
                     '/superadministracio/gestionar-accessos/',
                     '/developer/gestionar-accessos/')
         AND ROLS_VISUALITZAR = '78'
         AND ROLS_EDITAR = '78'
         AND ROLS_ENVIAR_MSG = '78') = 1,
  1, 0
);

SELECT @developer_matches AS PARES_DEVELOPER,
       @developer_id AS ID_DEVELOPER,
       @developer_submenu_ok AS PRECHECK_SUBMENU;

START TRANSACTION;

-- Idempotent: conserva ID=125 i les tres ACL, només reordena dins de Developer.
UPDATE apartats
SET NOM = 'Gestionar accessos',
    URL = '/developer/gestionar-accessos/',
    ID_NIVELL_PARE = @developer_id,
    NIVELL = @developer_nivell + 1
WHERE @developer_submenu_ok = 1
  AND ID = 125
  AND NOM IN ('Superadministració', 'Gestionar accessos')
  AND URL IN ('/gestionar-accessos.php',
              '/superadministracio/gestionar-accessos/',
              '/developer/gestionar-accessos/')
  AND ROLS_VISUALITZAR = '78'
  AND ROLS_EDITAR = '78'
  AND ROLS_ENVIAR_MSG = '78';

-- Comprovació: la fila 125 continua sent única i dependent de Developer.
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE,
       ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats WHERE ID IN (125, @developer_id) ORDER BY NIVELL, ID;

COMMIT;

-- Esperat: PRECHECK_SUBMENU=1; «Gestionar accessos» amb ID 125,
-- URL=/developer/gestionar-accessos/, NIVELL=Developer.NIVELL+1,
-- ID_NIVELL_PARE=ID_DEVELOPER i les 3 ACL exactament 78.
