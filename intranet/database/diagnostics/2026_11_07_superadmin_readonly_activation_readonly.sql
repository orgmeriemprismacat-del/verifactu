-- INTRA_DEV / SUPERADMIN · validacio abans de primera obertura en CONSULTA.
-- NOMES USE / SELECT / SHOW. Sense ALTER, INSERT, UPDATE, DELETE, CREATE,
-- information_schema, procediments o triggers.
-- No executar sobre PRE/PROD. No mostrar hash/contrasenyes.
USE `intra_dev`;

SELECT DATABASE() AS base_verificada, @@version AS versio_mysql, @@server_uuid AS servidor_mysql;

SHOW TABLE STATUS LIKE 'rols';
SHOW TABLE STATUS LIKE 'usuaris';
SHOW TABLE STATUS LIKE 'apartats';
SHOW TABLE STATUS LIKE 'access_manager_audit';

SELECT COUNT(*) AS superadmin_roles_exactes
FROM rols WHERE ID = 78 AND BINARY ROL = BINARY 'SUPERADMIN';

SELECT ID, USUARI, ROLS,
       CASE WHEN PASSWORD IS NOT NULL AND PASSWORD <> '' THEN 1 ELSE 0 END AS te_contrasenya
FROM usuaris
WHERE (ID = 1 AND BINARY USUARI = BINARY '77922662')
   OR (ID = 17 AND BINARY USUARI = BINARY 'meriem_developer')
ORDER BY ID;

SELECT COUNT(*) AS usuaris_superadmin_prevists
FROM usuaris
WHERE ((ID = 1 AND BINARY USUARI = BINARY '77922662')
    OR (ID = 17 AND BINARY USUARI = BINARY 'meriem_developer'))
  AND LOCATE('|78|', CONCAT('|', COALESCE(ROLS, ''), '|')) > 0;

SELECT COUNT(*) AS total_apartats,
       SUM(CASE WHEN LOCATE('|78|', CONCAT('|', COALESCE(ROLS_VISUALITZAR, ''), '|')) > 0
                THEN 1 ELSE 0 END) AS amb_superadmin_visualitzar,
       SUM(CASE WHEN LOCATE('|78|', CONCAT('|', COALESCE(ROLS_VISUALITZAR, ''), '|')) = 0
                THEN 1 ELSE 0 END) AS sense_superadmin_visualitzar,
       MAX(CHAR_LENGTH(ROLS_VISUALITZAR)) AS llargada_max_visualitzar,
       MAX(CHAR_LENGTH(ROLS_EDITAR)) AS llargada_max_editar,
       MAX(CHAR_LENGTH(ROLS_ENVIAR_MSG)) AS llargada_max_enviar
FROM apartats;

SELECT ID, URL, ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats
WHERE ID = 125 AND URL = '/gestionar-accessos.php';

SELECT COUNT(*) AS menus_protegits_exactes
FROM apartats
WHERE ID = 125 AND URL = '/gestionar-accessos.php'
  AND ROLS_VISUALITZAR = '78' AND ROLS_EDITAR = '78' AND ROLS_ENVIAR_MSG = '78';

SHOW COLUMNS FROM access_manager_audit;
SELECT COUNT(*) AS entrades_auditoria_abans_de_proves FROM access_manager_audit;

-- Esperat de la migracio comunicada: 1 rol exacte, 2 usuaris,
-- 110/110 apartats amb rol 78 en visualitzacio i 0 sense,
-- maxim ACL <= 20, un menu protegit ID 125, auditoria de 7 columnes.
-- No repetir les migracions manualment ni activar WRITE per aquest resultat.
