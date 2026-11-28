-- #2024 / #2023 / #2005 · WEB DEV read-only preflight.
-- Select web_dev manually. Run only with read-only privileges.
-- No student identifiers, addresses, free text, payment references or row exports.
-- Bootstrap and greenfield differ: confirm physical metadata first.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('inscripcions','factures');
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'
AND COLUMN_NAME IN ('ID','DNI','CORREU','USUARI','IDPAG','DATA_INSC','INSC CURS',
'PERENNE','INSC_MAILING','CERTIFICAT','OBS CERT','GENERAT','DATA_BAIXA',
'MOTIU_BAIXA','QUI_BAIXA','FACTURA_RELACIONADA','TIPUS_INSC')
ORDER BY ORDINAL_POSITION;
-- Stop if schema/columns differ. Status codes are bounded single-character
-- business flags; counts below are not evidence of approved transitions.
SELECT 'INSC CURS' AS camp, `INSC CURS` AS valor, COUNT(*) AS total
FROM inscripcions GROUP BY `INSC CURS`
UNION ALL SELECT 'PERENNE', PERENNE, COUNT(*) FROM inscripcions GROUP BY PERENNE
UNION ALL SELECT 'INSC_MAILING', INSC_MAILING, COUNT(*) FROM inscripcions GROUP BY INSC_MAILING;
SELECT COUNT(*) AS total,
COALESCE(SUM(DATA_BAIXA IS NOT NULL),0) AS amb_data_baixa,
COALESCE(SUM(NULLIF(TRIM(MOTIU_BAIXA),'') IS NOT NULL),0) AS amb_motiu,
COALESCE(SUM(NULLIF(TRIM(QUI_BAIXA),'') IS NOT NULL),0) AS amb_autor,
COALESCE(SUM(NULLIF(TRIM(CERTIFICAT),'') IS NOT NULL),0) AS amb_resultat,
COALESCE(SUM(NULLIF(TRIM(`OBS CERT`),'') IS NOT NULL),0) AS amb_historic,
COALESCE(SUM(CHAR_LENGTH(`OBS CERT`) >= 150),0) AS historic_al_limit,
COALESCE(SUM(GENERAT <> 0),0) AS generat_no_zero
FROM inscripcions;
-- Multiple enrollments per DNI are normal. Different emails are not by
-- themselves duplicates or errors. No identity consolidation is authorized.
SELECT COUNT(*) AS grups_dni,
COALESCE(SUM(n > 1),0) AS amb_diverses_matricules,
COALESCE(SUM(n_correus > 1),0) AS amb_correus_diferents,
COALESCE(SUM(n_usuaris > 1),0) AS amb_usuaris_diferents
FROM (
  SELECT DNI, COUNT(*) AS n,
    COUNT(DISTINCT NULLIF(TRIM(CORREU),'')) AS n_correus,
    COUNT(DISTINCT USUARI) AS n_usuaris
  FROM inscripcions WHERE NULLIF(TRIM(DNI),'') IS NOT NULL GROUP BY DNI
) AS identitats;
SELECT COUNT(*) AS grups_idpag,
COALESCE(SUM(n > 1),0) AS idpag_compartit,
COALESCE(SUM(n_dni > 1),0) AS idpag_multidni
FROM (
  SELECT IDPAG, COUNT(*) AS n, COUNT(DISTINCT DNI) AS n_dni
  FROM inscripcions WHERE IDPAG > 0 GROUP BY IDPAG
) AS pagaments;
-- Historic method dimension currently used by consulta.php, not proof of charge.
SELECT COUNT(DISTINCT i.ID) AS matricules_amb_relacio_legacy
FROM inscripcions i INNER JOIN factures f ON i.FACTURA_RELACIONADA = f.factura_relacionada
WHERE i.FACTURA_RELACIONADA > 0;
