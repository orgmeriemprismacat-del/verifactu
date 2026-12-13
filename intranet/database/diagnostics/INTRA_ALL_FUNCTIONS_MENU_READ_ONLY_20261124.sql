-- 2026-11-24 · Inventari operatiu de TOTS els apartats i funcionalitats de
-- la intranet PrisMa. Ús exclusiu de lectura a phpMyAdmin, preferentment
-- amb un compte SELECT/SHOW VIEW sobre intra_dev.
-- No executa DDL, DML, creació de comptes, permisos ni connexions SIF/WEB.
-- No exportar dades personals ni secrets. Revisar primer l'entorn i la BD.
USE intra_dev;

SELECT DATABASE() AS database_selected,
       CURRENT_USER() AS authenticated_db_account,
       @@version AS mysql_version;

SELECT TABLE_NAME, ENGINE, TABLE_ROWS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('apartats', 'funcionalitats', 'rols', 'usuaris')
ORDER BY TABLE_NAME;

-- Abans de confiar en els camps de la consulta següent, comparar la forma
-- real del catàleg amb les columnes llegides per IntranetDevHome i menu.php.
SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, DATA_TYPE,
       IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('apartats', 'funcionalitats')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Inventari de totes les entrades incloent agrupacions, ACL, missatges i
-- URLs amb i sense gateway. Res d'això no concedeix permisos.
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE, ORDRE, ICONA,
       ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats
ORDER BY NIVELL, ORDRE, ID;

-- Totes les funcions de la home / apartats, fins i tot les que no es mostren
-- perquè el rol, el pare, el backend o un flag les manté desactivades.
SELECT ID, ID_FUNCIO, NOM_FUNCIO, DESC_FUNCIO,
       APARTAT, ID_APARTAT_FUNCIO, ORDRE
FROM funcionalitats
ORDER BY APARTAT, ORDRE, ID;

-- Duplicats o rutes inconsistents. No corregir res automàticament.
SELECT URL, COUNT(*) AS num_apartats
FROM apartats
WHERE URL IS NOT NULL AND TRIM(URL) <> ''
GROUP BY URL
HAVING COUNT(*) > 1
ORDER BY num_apartats DESC, URL;

SELECT child.ID, child.NOM, child.URL, child.ID_NIVELL_PARE
FROM apartats AS child
LEFT JOIN apartats AS parent ON parent.ID = child.ID_NIVELL_PARE
WHERE child.ID_NIVELL_PARE IS NOT NULL
  AND child.ID_NIVELL_PARE <> 0
  AND parent.ID IS NULL
ORDER BY child.ID;

SELECT f.ID, f.NOM_FUNCIO, f.APARTAT, f.ID_APARTAT_FUNCIO
FROM funcionalitats f
LEFT JOIN apartats p ON p.ID = f.ID_APARTAT_FUNCIO
WHERE f.ID_APARTAT_FUNCIO IS NOT NULL
  AND f.ID_APARTAT_FUNCIO <> 0
  AND p.ID IS NULL
ORDER BY f.ID;

-- Recompte, NO certificació de pantalles disponibles.
SELECT
 (SELECT COUNT(*) FROM apartats) AS apartats_total,
 (SELECT COUNT(*) FROM funcionalitats) AS funcionalitats_total,
 (SELECT COUNT(*) FROM apartats WHERE URL IS NULL OR TRIM(URL) = '') AS apartats_sense_url;

-- IMPORTANT: correlacionar les URLs del resultat amb els inventaris CSV,
-- rutes rewrite d'intranet/public/.htaccess, els permisos per rol, flags
-- privats del runtime, el DocumentRoot i HTTP autenticat DEV abans de GO.
