-- WEB-DEV / UC118: diagnostic ONLY (03/11/2026), safe for phpMyAdmin.
-- Select DATABASE web_dev manually; no USE/DDL/UPDATE/INSERT/DELETE.
-- Only commercial course metadata; no learners, names or document numbers.
-- URL /descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol.
-- Do not create synthetic tariffs to make a failing preview pass.
SELECT DATABASE() AS base_seleccionada, CURRENT_DATE() AS data_servidor;

-- 1. Is the direct slug mapped to one valid course code?
SELECT a.ID AS id_url, a.URL, i.CODI_CURS, i.ESTAT AS estat_informacio
FROM amigable AS a
LEFT JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
ORDER BY i.ESTAT DESC
LIMIT 20;

-- 2. Does this code have a public, eligible edition?
-- Check calendar day calculation and the effective base price.
SELECT c.CURS, c.`ANY`, c.MES, c.ESTAT AS estat_curs, c.PUBLIC,
       c.DATAI AS inici_curs, c.DATAF AS final_curs,
       DATE_ADD(c.DATAI, INTERVAL 8 DAY) AS inici_mes_8_dies,
       c.HORES, c.ID_PREU, p.IMPORT AS preu_base,
       p.DATAI AS preu_data_inici, p.DATAF AS preu_data_fi
FROM curs AS c
LEFT JOIN preu AS p ON p.ID = c.ID_PREU
WHERE c.CURS IN (
    SELECT DISTINCT i.CODI_CURS FROM informacio AS i
    INNER JOIN amigable AS a ON a.ID = i.ID_AMIGABLE
    WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
      AND i.ESTAT = 1
)
ORDER BY c.`ANY` DESC, c.MES DESC
LIMIT 25;

-- 3. Are there currently valid, nonoverlapping group tiers for ID_PREU?
-- Different CURS/MES scopes may be intentionally distinct: do not dedupe.
SELECT d.ID, d.ID_PREU, d.CURS AS abast_curs, d.MES AS abast_edicio,
       d.NUM_ALUMN_MIN, d.NUM_ALUMN_MAX, d.PREU,
       d.DATAI AS tarifa_data_inici, d.DATAF AS tarifa_data_fi,
       CASE WHEN d.DATAI <= CURRENT_TIMESTAMP()
             AND (d.DATAF IS NULL OR d.DATAF >= CURRENT_TIMESTAMP())
            THEN 'VIGENT' ELSE 'NO_VIGENT' END AS vigencia
FROM descomptes_grup AS d
WHERE d.ID_PREU IN (
    SELECT DISTINCT c.ID_PREU FROM curs AS c
    WHERE c.CURS IN (
        SELECT DISTINCT i.CODI_CURS FROM informacio AS i
        INNER JOIN amigable AS a ON a.ID = i.ID_AMIGABLE
        WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol'
          AND i.ESTAT = 1
    )
)
ORDER BY d.ID_PREU, d.NUM_ALUMN_MIN, d.DATAI
LIMIT 100;

-- 4. Do the enrollment-window settings exist and remain in force?
SELECT TIPUS, VALOR, DATAI, DATAF
FROM params
WHERE TIPUS IN ('dies-inscriu-cursos', 'limit-editions')
ORDER BY TIPUS, DATAI DESC
LIMIT 50;
