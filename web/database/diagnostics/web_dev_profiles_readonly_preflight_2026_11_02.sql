-- WEB-DEV /perfils-professionals · preflight de lectura (NO DML).
-- Execute on web_dev after the usual backup; each query is safe/read-only.
-- Does not alter approved profiles or derive new accreditation from prior years.

-- The exact active CMS owner (expect exactly one row with non-empty HTML).
SELECT a.ID AS ID_URL, a.URL, p.ID AS ID_PAGINA, p.ESTAT,
       p.ID_CONTINGUT, LENGTH(c.CONTINGUT) AS BYTES_CONTINGUT, p.MODIFICAT
FROM amigable a
LEFT JOIN pagina p ON p.ID_URL=a.ID AND p.ESTAT=1
LEFT JOIN contingut c ON c.ID=p.ID_CONTINGUT
WHERE a.URL='/perfils-professionals';

-- Original profile FAQ block (type 3).
SELECT TIPUS, CURS, COUNT(*) AS PREGUNTES
FROM faq WHERE TIPUS=3 AND (APARTAT IS NULL OR APARTAT=0) AND CURS='TOTS'
GROUP BY TIPUS,CURS;

-- Current and prior school years, without copying approvals forward.
SELECT CURS_ESCOLAR, ID_PERFIL, COUNT(DISTINCT CODI) AS CODIS
FROM perfils
WHERE CURS_ESCOLAR IN ('2025/2026','2026/2027')
GROUP BY CURS_ESCOLAR,ID_PERFIL ORDER BY CURS_ESCOLAR DESC,ID_PERFIL;

-- Explicit pending profiles in active course information.
SELECT COUNT(*) AS CURSOS_AMB_PERFILS_PENDENTS
FROM informacio WHERE ESTAT=1 AND TIPUS_CURS='N'
AND COALESCE(TRIM(ID_PERFILS_PENDENT),'')<>'';

-- Public editions of current-year courses with approved profiles.
SELECT COUNT(DISTINCT c.ID_CURS) AS EDICIONS_PUBLIQUES_ACREDITADES
FROM curs c JOIN perfils p ON p.CODI=c.CURS
  AND p.CURS_ESCOLAR=c.CURS_ESCOLAR
  AND p.HORES=c.HORES AND p.CODI_GTAF=c.GTAF
WHERE c.CURS_ESCOLAR='2026/2027' AND c.PUBLIC=1 AND c.ESTAT='1';

-- Course-profile cover images available from the migrated dictionary.
SELECT COUNT(*) AS CURSOS_ACTIUS_AMB_IMATGE_PERFIL
FROM informacio i JOIN imatges m ON m.ID=i.ID_IMG_PERFIL WHERE i.ESTAT=1;


-- The exact original year transition parameter, if present and effective.
SELECT TIPUS, VALOR, DATAI, DATAF
FROM params WHERE TIPUS='DATAF_MAX_PERFILS_ANY_ANTERIOR'
ORDER BY DATAI DESC LIMIT 10;

-- Classification metadata used by the original card (read-only).
SELECT COUNT(*) AS INFORMACIO_AMB_FILTRES_ACTIUS
FROM informacio i INNER JOIN filtres f ON f.ID_INFO=i.ID AND f.TIPUS=1
WHERE i.ESTAT=1 AND i.TIPUS_CURS='N';
SELECT ID, NOM, ORDRE FROM nivells ORDER BY ORDRE, ID;

-- Profile 7's extra historical source from the original page.
SELECT COUNT(*) AS REGISTRES_GTAFS_SUBV FROM gtafs_subv;


-- 03/11/2026: Which stage really has records? Read-only counts.
-- Confirmed accreditation exactly as the original public profile list.
SELECT p.CURS_ESCOLAR, COUNT(DISTINCT CONCAT(p.ID_PERFIL, ':', p.CODI)) AS PERFILS_CONFIRMATS
FROM perfils p
JOIN perfils_list pl ON pl.ID=p.ID_PERFIL
JOIN informacio i ON i.CODI_CURS=p.CODI AND i.ESTAT=1 AND i.TIPUS_CURS='N'
JOIN amigable a ON a.ID=i.ID_AMIGABLE
WHERE p.CURS_ESCOLAR IN ('2025/2026', '2026/2027')
GROUP BY p.CURS_ESCOLAR ORDER BY p.CURS_ESCOLAR DESC;

-- Compare with the additional edition constraint previously hiding confirmed rows.
SELECT p.CURS_ESCOLAR, COUNT(DISTINCT CONCAT(p.ID_PERFIL, ':', p.CODI)) AS PERFILS_AMB_EDICIO_ACTIVA
FROM perfils p
JOIN informacio i ON i.CODI_CURS=p.CODI AND i.ESTAT=1 AND i.TIPUS_CURS='N'
WHERE p.CURS_ESCOLAR IN ('2025/2026','2026/2027')
AND EXISTS (
 SELECT 1 FROM curs c WHERE c.CURS=p.CODI AND c.CURS_ESCOLAR=p.CURS_ESCOLAR
 AND c.HORES=p.HORES AND c.GTAF=p.CODI_GTAF
 AND c.PUBLIC=1 AND c.ESTAT='1'
)
GROUP BY p.CURS_ESCOLAR;

-- Whether pending migration can be queried independently.
SELECT COUNT(*) AS EDICIONS_ANY_ACTUAL
FROM curs WHERE CURS_ESCOLAR='2026/2027' AND PUBLIC=1
AND ESTAT NOT IN ('0','P');
