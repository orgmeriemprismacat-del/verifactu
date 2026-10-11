-- Auditoria READ-ONLY de metadades de cursos en packs, abans d'activar PAY.
-- Executar a la BD WEB correcta de DEV/PRE (mai a sif_dev/factures).
-- No modifica dades ni consulta informació personal; només IDPAG/curs.
-- La consulta PAY és PagamentGrupAutomatic::$cnsInfoCurs.
-- Una fila retornada és un BLOQUEIG a estudiar, no una instrucció d'esborrar res.
-- Les dades d'info han de ser UNIQUES per codi de curs en actiu.

WITH pack_courses AS (
    SELECT DISTINCT
        i.IDPAG, i.ANY, i.MES, i.CURS
    FROM inscripcions AS i
    WHERE i.TIPUS_INSC = 'P'
      AND i.`INSC CURS` IN ('0', '1', 'M')
),
metadata AS (
    SELECT
        p.IDPAG, p.ANY, p.MES, p.CURS,
        MAX(c.NOM_CURS) AS nom_curs,
        MAX(c.HORES) AS hores,
        MAX(c.DATAI) AS inici,
        MAX(c.DATAF) AS fi,
        COUNT(inf.ID) AS info_actives,
        SUM(CASE WHEN a.URL IS NOT NULL
                   AND a.URL REGEXP '^/[A-Za-z0-9/_-]+/?$'
                 THEN 1 ELSE 0 END) AS urls_valides,
        MAX(CASE WHEN c.CURS IS NOT NULL THEN 1 ELSE 0 END) AS curs_elegible
    FROM pack_courses AS p
    LEFT JOIN curs AS c
        ON c.ANY = p.ANY AND c.MES = p.MES AND c.CURS = p.CURS
       AND c.PUBLIC = 1 AND c.CURS <> 'PROVA'
       AND c.CURS NOT LIKE '%0%' AND c.CURS NOT LIKE '%JOR%'
       AND c.ESTAT <> '0'
    LEFT JOIN informacio AS inf
        ON inf.CODI_CURS = c.CURS AND inf.ESTAT = 1
    LEFT JOIN amigable AS a
        ON a.ID = inf.ID_AMIGABLE
    GROUP BY p.IDPAG, p.ANY, p.MES, p.CURS
)
SELECT
    IDPAG, ANY, MES, CURS,
    nom_curs, hores, inici, fi,
    info_actives, urls_valides,
    CASE
        WHEN curs_elegible <> 1 THEN 'CURS_NO_ELEGIBLE'
        WHEN nom_curs IS NULL OR TRIM(nom_curs) = '' THEN 'NOM_BUIT'
        WHEN hores IS NULL OR CAST(hores AS UNSIGNED) NOT BETWEEN 1 AND 2000 THEN 'HORES_INVALIDES'
        WHEN inici IS NULL OR fi IS NULL OR DATE(fi) < DATE(inici) THEN 'DATES_INVALIDES'
        WHEN info_actives <> 1 THEN 'INFORMACIO_AMBIGUA_O_ABSENT'
        WHEN urls_valides <> 1 THEN 'URL_PUBLICA_INVALIDA_O_ABSENT'
        ELSE 'OK'
    END AS motiu_bloqueig
FROM metadata
WHERE curs_elegible <> 1
   OR nom_curs IS NULL OR TRIM(nom_curs) = ''
   OR hores IS NULL OR CAST(hores AS UNSIGNED) NOT BETWEEN 1 AND 2000
   OR inici IS NULL OR fi IS NULL OR DATE(fi) < DATE(inici)
   OR info_actives <> 1 OR urls_valides <> 1
ORDER BY IDPAG, ANY, MES, CURS;
