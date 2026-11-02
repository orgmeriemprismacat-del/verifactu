-- WEB-DEV / UC014: read-only audit of historical and pending professional profiles.
-- 2026-11-02. Run this exact file independently in original gestio and in
-- web_dev, with phpMyAdmin selecting the relevant database (no USE statements).
-- Do NOT run it against gestio_dev; its administrative schema is not the WEB
-- academic-profile destination in the reviewed 4BD migration plan.
-- No INSERT/UPDATE/CREATE/ALTER, no auto-promotion of previous-year profiles.

SELECT DATABASE() AS inspected_database, NOW() AS inspected_at;

-- 1. Confirmed profile coverage for each of the relevant academic years.
SELECT p.CURS_ESCOLAR, p.ID_PERFIL, pl.NOM AS PERFIL,
       COUNT(DISTINCT p.CODI) AS COURSE_CODES,
       COUNT(*) AS PROFILE_RELATION_ROWS
FROM perfils AS p
LEFT JOIN perfils_list AS pl ON pl.ID = p.ID_PERFIL
WHERE p.CURS_ESCOLAR IN ('2025/2026', '2026/2027')
GROUP BY p.CURS_ESCOLAR, p.ID_PERFIL, pl.NOM
ORDER BY p.CURS_ESCOLAR DESC, pl.NOM;

-- 2. Explicit pending values on active course information (source of truth).
SELECT COUNT(*) AS ACTIVE_INFORMATION_ROWS,
       SUM(CASE WHEN NULLIF(TRIM(COALESCE(ID_PERFILS_PENDENT, '')), '')
                    IS NOT NULL THEN 1 ELSE 0 END) AS ROWS_WITH_PENDING_IDS,
       COUNT(DISTINCT CASE
           WHEN NULLIF(TRIM(COALESCE(ID_PERFILS_PENDENT, '')), '') IS NOT NULL
           THEN CODI_CURS END) AS COURSE_CODES_WITH_PENDING_IDS
FROM informacio WHERE ESTAT = 1;

-- 3. Pending IDs by code, for reconciliation to the source, not for import.
SELECT CODI_CURS, ID_PERFILS_PENDENT,
       COUNT(*) AS ACTIVE_INFORMATION_ROWS
FROM informacio
WHERE ESTAT = 1
  AND NULLIF(TRIM(COALESCE(ID_PERFILS_PENDENT, '')), '') IS NOT NULL
GROUP BY CODI_CURS, ID_PERFILS_PENDENT
ORDER BY CODI_CURS, ID_PERFILS_PENDENT
LIMIT 500;

-- 4. Prior-year approved relations: confirmed currently versus explicitly
-- pending versus needing manual provenance review. Last status is NOT
-- permission to create pending or accredited records.
SELECT p.CODI, p.ID_PERFIL, pl.NOM AS PERFIL,
       CASE
           WHEN EXISTS (
               SELECT 1 FROM perfils AS current_p
               WHERE current_p.CODI = p.CODI
                 AND current_p.ID_PERFIL = p.ID_PERFIL
                 AND current_p.CURS_ESCOLAR = '2026/2027'
           ) THEN 'CONFIRMED_IN_2026_2027'
           WHEN EXISTS (
               SELECT 1 FROM informacio AS i
               WHERE i.CODI_CURS = p.CODI
                 AND i.ESTAT = 1
                 AND FIND_IN_SET(
                     CAST(p.ID_PERFIL AS CHAR),
                     REPLACE(COALESCE(i.ID_PERFILS_PENDENT, ''), '|', ',')
                 ) > 0
           ) THEN 'PENDING_EXPLICIT_IN_INFORMACIO'
           ELSE 'REVIEW_PREVIOUS_YEAR_ONLY'
       END AS RECONCILIATION_STATUS
FROM perfils AS p
LEFT JOIN perfils_list AS pl ON pl.ID = p.ID_PERFIL
WHERE p.CURS_ESCOLAR = '2025/2026'
GROUP BY p.CODI, p.ID_PERFIL, pl.NOM
ORDER BY p.CODI, p.ID_PERFIL
LIMIT 500;

-- 5. Pending IDs on currently published pack components. ETIQ_PERFIL in
-- info_pack is a commercial "hours_profileId" label, not accreditation proof.
SELECT DISTINCT pk.ID_PACK, i.CODI_CURS, i.ID_PERFILS_PENDENT,
       ip.ETIQ_PERFIL AS PACK_MARKETING_PROFILE_LABEL
FROM packs AS pk
INNER JOIN info_pack AS ip ON ip.ID_PACK = pk.ID_PACK
INNER JOIN curs AS c ON c.ID_CURS = pk.ID_CURS
INNER JOIN informacio AS i ON i.CODI_CURS = c.CURS
WHERE ip.ESTAT = 1 AND pk.PUBLIC = 1 AND c.PUBLIC = 1
  AND c.ESTAT NOT IN ('0', 'T') AND i.ESTAT = 1
  AND NULLIF(TRIM(COALESCE(i.ID_PERFILS_PENDENT, '')), '') IS NOT NULL
ORDER BY pk.ID_PACK, i.CODI_CURS
LIMIT 500;


-- 6. PROFILE_PENDING_BY_ID: summarize actual explicit pending IDs and preserve
-- their year-independent candidate status, even when some current-year
-- accreditations already exist. Compare this output from gestio/web_dev.
SELECT pl.ID AS ID_PERFIL, pl.NOM AS PERFIL,
       COUNT(DISTINCT i.CODI_CURS) AS CURSOS_PENDENTS
FROM perfils_list AS pl
INNER JOIN informacio AS i ON i.ESTAT = 1
    AND FIND_IN_SET(
        CAST(pl.ID AS CHAR),
        REPLACE(COALESCE(i.ID_PERFILS_PENDENT, ''), '|', ',')
    ) > 0
GROUP BY pl.ID, pl.NOM
ORDER BY pl.ID;
