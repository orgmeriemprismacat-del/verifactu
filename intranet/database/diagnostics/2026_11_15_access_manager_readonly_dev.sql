-- INTRA DEV · Gestionar accessos · diagnosi de només lectura
-- Executar en phpMyAdmin amb intra_dev seleccionada.
-- Aquest fitxer NO concedeix permisos ni modifica contrasenyes.
-- No compartir columnes PASSWORD, secrets, cookies, ni credencials.

-- Resum únic: el mateix conjunt de rutes que consulta el controlador.
-- Quan ROL_TOTAL=1, RUTES_TOTAL=1, TITULAR_AMB_ROL=1 i
-- RUTA_AMB_ACL_SUPERADMIN=1, les principals dades de permissions són correctes.
-- No comprova server_uuid del manifest privat ni flags de runtime.
SELECT
  DATABASE() AS BD,
  (SELECT COUNT(*) FROM rols WHERE UPPER(ROL) = 'SUPERADMIN') AS ROL_TOTAL,
  (SELECT COUNT(*) FROM apartats
   WHERE URL IN ('/developer/gestionar-accessos/',
                 '/superadministracio/gestionar-accessos/',
                 '/gestionar-accessos.php')) AS RUTES_TOTAL,
  (SELECT GROUP_CONCAT(CONCAT(ID, ':', URL) ORDER BY ID SEPARATOR ' | ')
   FROM apartats
   WHERE URL IN ('/developer/gestionar-accessos/',
                 '/superadministracio/gestionar-accessos/',
                 '/gestionar-accessos.php')) AS RUTES_TROBADES,
  (SELECT COUNT(*) FROM usuaris u JOIN rols r
     ON UPPER(r.ROL)='SUPERADMIN'
    AND FIND_IN_SET(CAST(r.ID AS CHAR),
                    REPLACE(COALESCE(u.ROLS,''),'|',','))>0
   WHERE BINARY u.USUARI=BINARY 'meriem_developer') AS TITULAR_AMB_ROL,
  (SELECT COUNT(*) FROM apartats a JOIN rols r
     ON UPPER(r.ROL)='SUPERADMIN'
    AND FIND_IN_SET(CAST(r.ID AS CHAR),
                    REPLACE(COALESCE(a.ROLS_VISUALITZAR,''),'|',','))>0
   WHERE a.URL IN ('/developer/gestionar-accessos/',
                   '/superadministracio/gestionar-accessos/',
                   '/gestionar-accessos.php')) AS RUTA_AMB_ACL_SUPERADMIN;

SELECT DATABASE() AS database_selected;

-- Un únic ID numèric SUPERADMIN (a l'històric documentat: 78).
SELECT ID AS superadmin_role_id, ROL
FROM rols
WHERE UPPER(TRIM(ROL)) = 'SUPERADMIN';

-- Comprovar els dos comptes titulars sense exposar cap contrasenya.
-- La pertinença es calcula amb el rols.ID real, no amb un número suposat.
SELECT u.ID, u.USUARI, u.ROLS,
       (SELECT COUNT(*)
        FROM rols r
        WHERE UPPER(TRIM(r.ROL)) = 'SUPERADMIN'
          AND FIND_IN_SET(CAST(r.ID AS CHAR),
                          REPLACE(COALESCE(u.ROLS, ''), '|', ',')) > 0
       ) AS superadmin_memberships
FROM usuaris u
WHERE (u.ID = 1 AND BINARY u.USUARI = BINARY '77922662')
   OR (u.ID = 17 AND BINARY u.USUARI = BINARY 'meriem_developer')
ORDER BY u.ID;

-- Una sola de les tres URL de compatibilitat, preferentment la canònica.
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE,
       ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats
WHERE URL IN (
    '/gestionar-accessos.php',
    '/superadministracio/gestionar-accessos/',
    '/developer/gestionar-accessos/'
)
ORDER BY ID;

-- L'apartat canònic hauria de ser ID 125, fill del Developer real.
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE, ROLS_VISUALITZAR
FROM apartats
WHERE ID = 125
   OR LOWER(TRIM(NOM)) IN ('developer', 'devolper')
   OR URL IN ('/developer/', '/devolper/')
ORDER BY NIVELL, ID;

-- Comprova només l'existència de la taula; no mostra auditoria ni dades.
SHOW TABLES LIKE 'access_manager_audit';
