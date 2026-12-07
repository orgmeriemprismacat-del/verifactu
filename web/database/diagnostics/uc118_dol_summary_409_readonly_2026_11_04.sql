-- UC118/UC091: diagnòstic de l'edició DOL/11/2026 a WEB-DEV.
-- NOMÉS SELECT. No registra matrícules, no canvia preus, no assigna IDPAG.
-- L'últim camp mostra si el preu encara coincideix amb els trams declarats.
-- Si la persona ha escollit una altra edició/curs, adapta únicament
-- CURS/ANY/MES i valida la font comercial abans d'interpretar el resultat.

SELECT DATABASE() AS schema_actual, 'web_dev' AS schema_diagnosticat,
       CURRENT_TIMESTAMP AS consulta_data_hora;

-- Exactament una edició pública/activa per CURS+ANY+MES, com exigeixen
-- Uc118GroupCurrentPriceGuard i Uc091GroupTierQuoteReader.
SELECT c.CURS, c.ANY, c.MES,
       COUNT(*) AS files_edicio,
       SUM(c.PUBLIC=1 AND c.ESTAT NOT IN ('0','T')) AS files_elegibles,
       MIN(c.ID_PREU) AS id_preu_min,
       MAX(c.ID_PREU) AS id_preu_max,
       MIN(c.HORES) AS hores_min,
       MAX(c.HORES) AS hores_max
FROM web_dev.curs AS c
WHERE c.CURS='DOL' AND c.ANY=2026 AND c.MES='11'
GROUP BY c.CURS,c.ANY,c.MES;

-- El codi del resum exigeix una base vigent i dades acadèmiques vàlides.
SELECT c.CURS,c.ANY,c.MES,c.ID_PREU,c.HORES,c.PUBLIC,c.ESTAT,
       c.DATAI,c.DATAF,c.DATA_RESOL,
       p.IMPORT AS preu_base,p.DATAI AS preu_inici,p.DATAF AS preu_fi,
       CASE WHEN p.ID IS NULL THEN 'PREU_BASE_INEXISTENT'
            WHEN p.DATAI>CURRENT_TIMESTAMP THEN 'PREU_BASE_FUTUR'
            WHEN p.DATAF IS NOT NULL AND p.DATAF<CURRENT_TIMESTAMP THEN 'PREU_BASE_CADUCAT'
            ELSE 'PREU_BASE_VIGENT'
       END AS diagnosi_base
FROM web_dev.curs AS c
LEFT JOIN web_dev.preu AS p ON p.ID=c.ID_PREU
WHERE c.CURS='DOL' AND c.ANY=2026 AND c.MES='11'
ORDER BY c.ID_PREU;

-- Abast, preu, solapaments: cap prioritat inventada entre TOTS i curs/hores.
SELECT d.ID,d.ID_PREU,d.CURS AS tram_curs,d.MES AS tram_mes,
       d.NUM_ALUMN_MIN,d.NUM_ALUMN_MAX,d.PREU,d.DATAI,d.DATAF,
       CASE WHEN d.DATAI<=CURRENT_TIMESTAMP
                 AND (d.DATAF IS NULL OR d.DATAF>=CURRENT_TIMESTAMP)
            THEN 'VIGENT' ELSE 'NO_VIGENT' END AS vigencia,
       CASE WHEN d.CURS IN ('TOTS','DOL','40')
                 AND d.MES IN ('TOTS','11')
            THEN 'ABAST_APLICABLE' ELSE 'ABAST_ALTRE' END AS abast
FROM web_dev.descomptes_grup AS d
WHERE d.ID_PREU=4
ORDER BY d.NUM_ALUMN_MIN,d.NUM_ALUMN_MAX,d.ID;

-- Per a cada nombre de participants, esperem una única tarifa vigent.
-- 3/4 = 77 €, 5/9 = 76 €, >=10 = 70 € segons els trams aprovats.
WITH membres AS (
    SELECT 3 AS n UNION ALL SELECT 4 UNION ALL SELECT 5
    UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10
    UNION ALL SELECT 11
)
SELECT m.n AS participants,
       COUNT(d.ID) AS nombre_trams_elegibles,
       MIN(d.PREU) AS import_minim,
       MAX(d.PREU) AS import_maxim,
       CASE WHEN COUNT(d.ID)=1 THEN 'UN_TRAM' WHEN COUNT(d.ID)=0
            THEN 'SENSE_TRAM' ELSE 'TRAMS_AMBIGUS' END AS diagnosi
FROM membres AS m
LEFT JOIN web_dev.descomptes_grup AS d
    ON d.ID_PREU=4
   AND d.NUM_ALUMN_MIN<=m.n
   AND (d.NUM_ALUMN_MAX IS NULL OR d.NUM_ALUMN_MAX=0 OR d.NUM_ALUMN_MAX>=m.n)
   AND d.DATAI<=CURRENT_TIMESTAMP
   AND (d.DATAF IS NULL OR d.DATAF>=CURRENT_TIMESTAMP)
   AND d.CURS IN ('TOTS','DOL','40')
   AND d.MES IN ('TOTS','11')
GROUP BY m.n ORDER BY m.n;
