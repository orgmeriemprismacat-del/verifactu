-- PrisMa WEB-DEV. Diagnose exact pack detail failure without changing any data.
-- Run in phpMyAdmin selecting web_dev. Repeat on gestio as a SOURCE COMPARISON
-- only if the status or links diverge. Do NOT run any INSERT/UPDATE.
-- Pack: 10025 /packs/activitats-competencials-microhabilitats-comunicatives.
-- The AJAX handler maps 2603, 2605, 2606 and 2624 to a generic unavailable message.

SELECT DATABASE() AS base_dades, NOW() AS data_servidor, CURRENT_DATE() AS dia_actual;

-- 1. Route and current status. 2603 means a matching info_pack row has ESTAT=0.
--    If there is no row in info_pack, the original constructor raises 2604.
SELECT
    a.ID AS id_amigable, a.URL AS ruta,
    ip.ID AS id_info_pack, ip.ID_PACK AS id_pack,
    ip.ESTAT AS estat_info_pack, ip.TITOL AS titol_pack,
    CASE
      WHEN ip.ID IS NULL THEN 'SENSE_REGISTRE_INFO_PACK'
      WHEN ip.ESTAT = 1 THEN 'ACTIU'
      WHEN ip.ESTAT = 0 THEN 'INACTIU_2603'
      ELSE 'ESTAT_NO_PREVIST'
    END AS diagnostic_estat
FROM amigable a
LEFT JOIN info_pack ip ON ip.ID_URL = a.ID
WHERE a.URL = '/packs/activitats-competencials-microhabilitats-comunicatives'
ORDER BY ip.ID;

-- 2. All constituents and exactly which of them pass the InfoPack constructor filter.
--    PUBLIC in packs is INDEPENDENT of PUBLIC in curs. Do not force either to 1.
SELECT
    p.ID_PACK, p.ID_CURS,
    p.PUBLIC AS public_relacio_pack,
    c.CURS AS codi_curs, c.CURS_ESCOLAR, c.HORES,
    c.ANY, c.MES, c.DATAI AS inici, c.DATAF AS fi,
    c.PUBLIC AS public_curs, c.ESTAT AS estat_curs,
    i.ID AS id_informacio, i.ESTAT AS estat_informacio,
    CASE
      WHEN c.ID_CURS IS NULL THEN 'FALTA_CURS'
      WHEN i.ID IS NULL THEN 'FALTA_INFORMACIO'
      WHEN p.PUBLIC=1 AND c.PUBLIC=1 AND c.CURS!='PROVA'
       AND c.CURS NOT LIKE '%0%' AND c.ESTAT!='0'
       AND i.ESTAT=1 AND c.CURS NOT LIKE '%JOR%'
      THEN 'PASSA_FILTRE_INFO_PACK'
      ELSE 'EXCLOS_DE_FITXA'
    END AS diagnostic_component
FROM packs p
LEFT JOIN curs c ON c.ID_CURS=p.ID_CURS
LEFT JOIN informacio i ON i.CODI_CURS=c.CURS
WHERE p.ID_PACK=10025
ORDER BY c.DATAI, p.ID_CURS, i.ID;

-- 3. Optional related courses and packs. 2624 can arise when an optional
--    related pack has closed editions (Pack::__construct), hiding the main page.
--    Missing ID_NIVELL/ID_REL would instead surface 2617/2618.
SELECT
    f.ID_INFO, f.ID_NIVELL, f.ID_REL, f.ID_PACK_REL,
    f.DATAI, f.DATAF,
    CASE WHEN f.DATAI<=CURRENT_TIME
           AND (f.DATAF IS NULL OR CURRENT_TIME<=f.DATAF)
         THEN 'VIGENT_SEGONS_LEGACY'
         ELSE 'FORA_DE_FILTRE_LEGACY'
    END AS filtre_vigent
FROM filtres f
WHERE f.ID_INFO=10025
ORDER BY f.DATAI DESC;

-- 4. Availability configuration used by both InfoPack and Pack, including
--    the legacy time-window expression (not a corrected or inferred rule).
SELECT
    TIPUS, VALOR, DATAI, DATAF,
    CASE WHEN DATAI<=CURRENT_TIME
           AND (DATAF IS NULL OR CURRENT_TIME<=DATAF)
         THEN 'VIGENT_SEGONS_LEGACY'
         ELSE 'FORA_DE_FILTRE_LEGACY'
    END AS param_vigent
FROM params
WHERE TIPUS IN ('dies-inscriu-cursos', 'limit-filtre-info-packs')
ORDER BY TIPUS, DATAI;

-- Interpretation:
-- * ESTAT=0 in WEB and ESTAT=1 in gestio: investigate migration provenance;
--   do not flip flags blindly.
-- * Some components excluded: inspect PUBLIC/ESTAT and missing referenced rows.
-- * No eligible components: the main detail cannot be safely rendered.
-- * A closed OPTIONAL related pack must not invalidate the pack 10025 itself;
--   handled defensively in InfoPack with the corresponding code patch.
-- * A successful query does not authorize activating a pack, taking payment,
--   or modifying a fiscal price.
