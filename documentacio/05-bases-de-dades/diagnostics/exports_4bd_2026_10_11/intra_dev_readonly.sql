-- READ ONLY. Executar amb phpMyAdmin al servidor d'INTRANET.
-- Cada SELECT s'exporta com CSV separat, incloent capcaleres.

-- DESAR COM: intra_notificacions.csv
SELECT ID AS NOTIFICACIO_ID, ORIGEN_SISTEMA, ID_EVENT_ORIGEN,
       UUID_INCIDENCIA_SIF, ESTAT_ORIGEN, SEVERITAT
FROM intra_dev.notificacions ORDER BY ID;

-- DESAR COM: intra_notificacions_usuaris.csv
-- Només identificadors tecnics; protegir CSV, no publicar a GitHub.
SELECT NOTIFICACIO_ID, USUARI_ID
FROM intra_dev.notificacions_usuaris
ORDER BY NOTIFICACIO_ID,USUARI_ID;

-- Comprovacio de permisos: rols historics no equivalen a autoritzacio vigent.
SELECT 'SENSE_CAP_ROL' AS CHECK_CODE, COUNT(*) AS N
FROM intra_dev.notificacions_usuaris n
WHERE NOT EXISTS (SELECT 1 FROM intra_dev.intra_user_role r WHERE r.USUARI_ID=n.USUARI_ID);

SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris','intra_user_role')
ORDER BY TABLE_NAME,CONSTRAINT_TYPE,CONSTRAINT_NAME;
