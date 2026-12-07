-- INTRA_DEV / SUPERADMIN / DML ONLY.
-- No information_schema, ALTER TABLE, CREATE TABLE, procedures or triggers.
-- Usar NOMES amb phpMyAdmin dins intra_dev. Còpia de seguretat prèvia.
-- Comptes reals: 77922662 (ID 1), meriem_developer (ID 17).
-- La contrasenya de 77922662 NO es modifica.
--
-- Les columnes actuals són usuaris.ROLS VARCHAR(50) i les 3 ACL
-- d'apartats VARCHAR(20). A 2026-11-07: 109 apartats, màxim 15
-- caràcters per ROLS_VISUALITZAR i MAX(rols.ID)=77.
-- L'ID nou NO es pressuposa: es comprova abans d'actualitzar ACLs.
USE `intra_dev`;

-- Condicions prèvies verificades, sense consultar metadades protegides.
SET @sa_existing := (SELECT COUNT(*) FROM rols WHERE UPPER(ROL) = 'SUPERADMIN');
SET @sa_existing_menu := (
  SELECT COUNT(*) FROM apartats WHERE URL = '/gestionar-accessos.php'
);
SET @sa_precheck := IF(
    DATABASE() = 'intra_dev'
    AND (SELECT COUNT(*) FROM usuaris
         WHERE (ID = 1 AND BINARY USUARI = BINARY '77922662')
            OR (ID = 17 AND BINARY USUARI = BINARY 'meriem_developer')) = 2
    AND (SELECT COUNT(*) FROM usuaris
         WHERE LOWER(USUARI) IN ('77922662', 'meriem_developer')) = 2
    AND (SELECT COUNT(*) FROM apartats) > 0
    AND @sa_existing <= 1
    AND @sa_existing_menu <= 1
    AND (SELECT COUNT(*) FROM apartats
         WHERE URL = '/gestionar-accessos.php'
           AND NOM <> 'Superadministració') = 0,
    1, 0
);

START TRANSACTION;

-- MySQL assigna un ID de rol real; no es fa servir MAX(ID)+1.
INSERT INTO rols (ROL)
SELECT 'SUPERADMIN'
WHERE @sa_precheck = 1 AND @sa_existing = 0;

SET @sa_id := (
  SELECT IF(COUNT(*) = 1, MIN(ID), NULL)
  FROM rols WHERE UPPER(ROL) = 'SUPERADMIN'
);
SET @sa_token := CAST(@sa_id AS CHAR);
SET @sa_max_acl := (
  SELECT COALESCE(MAX(CHAR_LENGTH(ROLS_VISUALITZAR)), 0) FROM apartats
);
SET @sa_max_user := (
  SELECT COALESCE(MAX(CHAR_LENGTH(COALESCE(ROLS,''))), 0)
  FROM usuaris WHERE ID IN (1,17)
);

-- Mesurem la mida del valor final per cada fila; si ja conté l'ID,
-- no hi afegirem caràcters. Això permet reexecutar sense duplicats.
SET @sa_max_acl_final := (
  SELECT COALESCE(MAX(
    CHAR_LENGTH(COALESCE(ROLS_VISUALITZAR,'')) +
    IF(FIND_IN_SET(@sa_token,
       REPLACE(COALESCE(ROLS_VISUALITZAR,''),'|',',')) = 0,
       CHAR_LENGTH(@sa_token) +
         IF(COALESCE(ROLS_VISUALITZAR,'')='',0,1), 0)
  ), 0) FROM apartats
);
SET @sa_max_user_final := (
  SELECT COALESCE(MAX(
    CHAR_LENGTH(COALESCE(ROLS,'')) +
    IF(FIND_IN_SET(@sa_token,
       REPLACE(COALESCE(ROLS,''),'|',',')) = 0,
       CHAR_LENGTH(@sa_token) +
         IF(COALESCE(ROLS,'')='',0,1), 0)
  ), 0) FROM usuaris WHERE ID IN (1,17)
);

-- La longitud final es valida ABANS dels updates, fins i tot
-- si la migració ja s'ha executat anteriorment.
SET @sa_safe := IF(
    @sa_precheck = 1 AND @sa_id IS NOT NULL AND @sa_id > 0
    AND @sa_max_acl_final <= 20
    AND @sa_max_user_final <= 50
    AND CHAR_LENGTH(@sa_token) <= 20
    AND (SELECT COUNT(*) FROM usuaris
         WHERE ID NOT IN (1,17)
           AND FIND_IN_SET(@sa_token,
               REPLACE(COALESCE(ROLS,''),'|',',')) > 0) = 0,
    1, 0
);

-- TOTES les escriptures següents estan condicionades a @sa_safe=1.
-- Es mantenen literalment els rols que ja tenia cada usuari, inclòs 0.
UPDATE usuaris
SET ROLS = IF(COALESCE(ROLS,'') = '',
              @sa_token, CONCAT(ROLS, '|', @sa_token))
WHERE @sa_safe = 1
  AND ((ID = 1 AND BINARY USUARI = BINARY '77922662')
    OR (ID = 17 AND BINARY USUARI = BINARY 'meriem_developer'))
  AND FIND_IN_SET(@sa_token,
      REPLACE(COALESCE(ROLS,''),'|',',')) = 0;

-- Visibilitat en TOTS els apartats. Cap ACL d'edició o missatgeria
-- d'apartats existents no es modifica.
UPDATE apartats
SET ROLS_VISUALITZAR =
    IF(ROLS_VISUALITZAR = '', @sa_token,
       CONCAT(ROLS_VISUALITZAR, '|', @sa_token))
WHERE @sa_safe = 1
  AND FIND_IN_SET(@sa_token,
      REPLACE(ROLS_VISUALITZAR,'|',',')) = 0;

SET @sa_order := (
  SELECT COALESCE(MAX(ORDRE),0) + 10
  FROM apartats WHERE NIVELL=1 AND ID_NIVELL_PARE=0
);

-- Únic apartat tècnic exclusiu de SUPERADMIN.
INSERT INTO apartats
  (ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE,
   ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG,
   ORDRE, ANTIBUG)
SELECT
  '<span class=''material-icons''>settings</span>',
  'Superadministració', 1, '/gestionar-accessos.php', 0,
  @sa_token, @sa_token, @sa_token,
  @sa_order, CURRENT_TIMESTAMP
WHERE @sa_safe = 1 AND @sa_existing_menu = 0;

-- Idempotència: si es repeteix, només el propi apartat tècnic
-- conserva les tres columnes reservades exclusivament a SUPERADMIN.
UPDATE apartats
SET ROLS_VISUALITZAR = @sa_token,
    ROLS_EDITAR = @sa_token,
    ROLS_ENVIAR_MSG = @sa_token
WHERE @sa_safe = 1
  AND URL = '/gestionar-accessos.php'
  AND NOM = 'Superadministració';

-- Evidència abans del COMMIT. Tots els valors esperats han de quadrar.
SET @sa_owners := (
  SELECT COUNT(*) FROM usuaris
  WHERE ID IN (1,17)
    AND FIND_IN_SET(@sa_token,
        REPLACE(COALESCE(ROLS,''),'|',',')) > 0
);
SET @sa_menu := (
  SELECT COUNT(*) FROM apartats
  WHERE URL = '/gestionar-accessos.php'
    AND ROLS_VISUALITZAR = @sa_token
    AND ROLS_EDITAR = @sa_token
    AND ROLS_ENVIAR_MSG = @sa_token
);
SET @sa_total := (SELECT COUNT(*) FROM apartats);
SET @sa_visible := (
  SELECT COUNT(*) FROM apartats
  WHERE FIND_IN_SET(@sa_token,
      REPLACE(ROLS_VISUALITZAR,'|',',')) > 0
);

SELECT
  @sa_precheck AS PRECHECK,
  @sa_safe AS SAFE_TO_WRITE,
  @sa_id AS SUPERADMIN_ROLE_ID,
  @sa_owners AS OWNERS_WITH_ROLE,
  @sa_menu AS PROTECTED_MENU_ROWS,
  @sa_total AS TOTAL_APARTATS,
  @sa_visible AS AMB_SUPERADMIN,
  @sa_max_acl AS LONGITUD_ACL_ABANS,
  @sa_max_acl_final AS LONGITUD_ACL_DESPRES,
  @sa_max_user AS LONGITUD_USUARIS_ABANS,
  @sa_max_user_final AS LONGITUD_USUARIS_DESPRES;

COMMIT;

-- Comprovació final sense information_schema i sense mostrar contrasenyes.
SELECT ID, ROL FROM rols WHERE UPPER(ROL)='SUPERADMIN';
SELECT ID, USUARI, ROLS FROM usuaris WHERE ID IN (1,17) ORDER BY ID;
SELECT ID, NOM, URL, ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats WHERE URL = '/gestionar-accessos.php';
SELECT
  COUNT(*) AS TOTAL_APARTATS,
  SUM(FIND_IN_SET(@sa_token,
      REPLACE(ROLS_VISUALITZAR,'|',',')) > 0) AS AMB_SUPERADMIN
FROM apartats;
