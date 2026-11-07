-- INTRANET DEV / Fase 2 de 2 / ALTA DEL ROL I PERMISOS.
-- Executar despres de 2026_11_07_000001_superadmin_phpmyadmin_schema_dev.sql.
-- NO procedures, NO triggers, NO DELETE, NO contrasenyes.
-- Scripts idempotents: els IDs existents no es dupliquen. Rols previs intactes.
-- Aquesta migracio actua NOMES sobre intra_dev.
-- Usuaris verificats: ID=1 USUARI=77922662 i ID=17 USUARI=meriem_developer.
USE `intra_dev`;

-- Fail-closed sense rutines: totes les escriptures requeriran aquesta guarda.
SET @sa_preflight_ok := IF(
    DATABASE() = 'intra_dev'
    AND (SELECT COUNT(*) FROM usuaris
         WHERE (ID=1 AND BINARY USUARI=BINARY '77922662')
            OR (ID=17 AND BINARY USUARI=BINARY 'meriem_developer')) = 2
    AND (SELECT COUNT(*) FROM usuaris
         WHERE LOWER(USUARI) IN ('77922662','meriem_developer')) = 2
    AND (SELECT COUNT(*) FROM apartats) > 0
    AND (SELECT COUNT(*) FROM rols WHERE UPPER(ROL)='SUPERADMIN') <= 1
    AND (SELECT COUNT(*) FROM apartats
         WHERE URL='/gestionar-accessos.php') <= 1
    AND (SELECT COUNT(*) FROM apartats
         WHERE URL='/gestionar-accessos.php'
           AND NOM <> 'Superadministració') = 0
    AND (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA='intra_dev'
           AND TABLE_NAME IN ('rols','usuaris','apartats','access_manager_audit')
           AND ENGINE='InnoDB') = 4
    AND (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='access_manager_audit'
           AND COLUMN_NAME IN ('before_value','after_value')) = 2
    AND (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA='intra_dev'
           AND ((TABLE_NAME='usuaris' AND COLUMN_NAME='ROLS')
             OR (TABLE_NAME='apartats' AND COLUMN_NAME IN
              ('ROLS_VISUALITZAR','ROLS_EDITAR','ROLS_ENVIAR_MSG')))
           AND CHARACTER_MAXIMUM_LENGTH >= 255) = 4,
    1, 0
);
SELECT @sa_preflight_ok AS PRECHECK_1_REQUIRED;

START TRANSACTION;

-- No inventem un ID; MySQL dona el seguent ID del catalog rols.
INSERT INTO rols (ROL)
SELECT 'SUPERADMIN'
WHERE @sa_preflight_ok=1
  AND NOT EXISTS (SELECT 1 FROM rols WHERE UPPER(ROL)='SUPERADMIN');

SET @sa_id := (
    SELECT CASE WHEN COUNT(*)=1 THEN MIN(ID) ELSE NULL END
    FROM rols WHERE UPPER(ROL)='SUPERADMIN'
);
SET @sa_token := CAST(@sa_id AS CHAR);

-- Bloquegem assignacions si un tercer usuari ja posseeix aquest rol.
SET @sa_safe := IF(
    @sa_preflight_ok=1
    AND @sa_id IS NOT NULL AND @sa_id > 0
    AND (SELECT COUNT(*) FROM usuaris
         WHERE ID NOT IN (1,17)
           AND FIND_IN_SET(@sa_token,
               REPLACE(COALESCE(ROLS,''),'|',',')) > 0) = 0,
    1, 0
);

-- Conservem TOT el que hi ha a ROLS, inclos el token legacy 0.
UPDATE usuaris
SET ROLS = CONCAT(
    CASE WHEN TRIM(BOTH '|' FROM COALESCE(ROLS,''))=''
         THEN '' ELSE CONCAT(TRIM(BOTH '|' FROM ROLS),'|') END,
    @sa_token
)
WHERE @sa_safe=1
  AND ((ID=1 AND BINARY USUARI=BINARY '77922662')
    OR (ID=17 AND BINARY USUARI=BINARY 'meriem_developer'))
  AND FIND_IN_SET(@sa_token, REPLACE(COALESCE(ROLS,''),'|',','))=0;

-- Permis de visualitzacio a tots els apartats existents.
-- NO toquem ROLS_EDITAR ni ROLS_ENVIAR_MSG dels apartats antics.
UPDATE apartats
SET ROLS_VISUALITZAR = CONCAT(
    CASE WHEN TRIM(BOTH '|' FROM ROLS_VISUALITZAR)=''
         THEN '' ELSE CONCAT(TRIM(BOTH '|' FROM ROLS_VISUALITZAR),'|') END,
    @sa_token
)
WHERE @sa_safe=1
  AND FIND_IN_SET(@sa_token, REPLACE(ROLS_VISUALITZAR,'|',','))=0;

SET @sa_menu_order := (
    SELECT COALESCE(MAX(ORDRE),0)+10
    FROM apartats WHERE NIVELL=1 AND ID_NIVELL_PARE=0
);

-- Aquesta pantalla nomes ha de ser visible per SUPERADMIN, no ADMIN.
INSERT INTO apartats
  (ICONA,NOM,NIVELL,URL,ID_NIVELL_PARE,ROLS_VISUALITZAR,
   ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG)
SELECT
  '<span class=''material-icons''>settings</span>',
  'Superadministració',1,'/gestionar-accessos.php',0,
  @sa_token,@sa_token,@sa_token,@sa_menu_order,CURRENT_TIMESTAMP
WHERE @sa_safe=1
  AND NOT EXISTS (
    SELECT 1 FROM apartats WHERE URL='/gestionar-accessos.php'
  );

-- Si l'apartat ja existeix (reexecucio), assegurar exclusivitat.
UPDATE apartats
SET ROLS_VISUALITZAR=@sa_token,
    ROLS_EDITAR=@sa_token,
    ROLS_ENVIAR_MSG=@sa_token
WHERE @sa_safe=1
  AND URL='/gestionar-accessos.php'
  AND NOM='Superadministració';

-- Evidencia al final: REQUIEREIX SAFE=1, dos usuaris i un apartat.
SELECT
  @sa_preflight_ok AS PRECHECK,
  @sa_safe AS SAFE_TO_WRITE,
  @sa_id AS SUPERADMIN_ROLE_ID,
  (SELECT COUNT(*) FROM usuaris
   WHERE ID IN (1,17)
     AND FIND_IN_SET(@sa_token,
        REPLACE(COALESCE(ROLS,''),'|',','))>0) AS OWNERS_WITH_ROLE,
  (SELECT COUNT(*) FROM apartats
   WHERE URL='/gestionar-accessos.php'
     AND ROLS_VISUALITZAR=@sa_token
     AND ROLS_EDITAR=@sa_token
     AND ROLS_ENVIAR_MSG=@sa_token) AS PROTECTED_MENU_ROWS;

COMMIT;

-- Postflight de lectura. Resultat esperat:
-- 77922662: 6|7|70|71|77|0|<ID SUPERADMIN>
-- meriem_developer: 1|8|<ID SUPERADMIN>
SELECT ID, ROL FROM rols WHERE UPPER(ROL)='SUPERADMIN';
SELECT ID, USUARI, ROLS FROM usuaris WHERE ID IN (1,17) ORDER BY ID;
SELECT ID,NOM,URL,ROLS_VISUALITZAR,ROLS_EDITAR,ROLS_ENVIAR_MSG
FROM apartats WHERE URL='/gestionar-accessos.php';
SELECT COUNT(*) AS TOTAL_APARTATS,
       SUM(FIND_IN_SET(@sa_token,
           REPLACE(ROLS_VISUALITZAR,'|',',')) > 0) AS AMB_SUPERADMIN
FROM apartats;
