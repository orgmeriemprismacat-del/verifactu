-- READ ONLY. Execute only after selecting and verifying WEB-DEV connection.
-- Never imports bootstrap, creates tables, updates records or invokes SIF.
SELECT DATABASE() AS actual_database,
       CASE WHEN DATABASE() = 'web_dev' THEN 'WEB_DEV_OK' ELSE 'WRONG_DATABASE_NO_GO' END AS environment_gate;

-- Require exactly one active CMS page for each WWW generic destination.
SELECT a.URL, COUNT(p.ID) AS active_page_count,
       SUM(CASE WHEN c.ID IS NULL THEN 1 ELSE 0 END) AS missing_content_count
FROM amigable a
LEFT JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1
LEFT JOIN contingut c ON c.ID = p.ID_CONTINGUT
WHERE a.URL IN (
  '/avis-legal', '/politica-privacitat', '/cookies', '/qui-som',
  '/metodologia', '/nomenaments-juliol', '/preguntes-frequents',
  '/activitats-formacio-interes-serveis-socials', '/reconeixements-certificacio'
)
GROUP BY a.URL ORDER BY a.URL;

SELECT COUNT(*) AS general_faq_count
FROM faq
WHERE TIPUS = 1 AND (APARTAT = 0 OR APARTAT IS NULL) AND CURS = 'TOTS';

SELECT COUNT(*) AS invalid_faq_count
FROM faq
WHERE TIPUS = 1 AND (APARTAT = 0 OR APARTAT IS NULL) AND CURS = 'TOTS'
  AND (PREGUNTA IS NULL OR PREGUNTA = '' OR RESPOSTA IS NULL OR RESPOSTA = '');

-- Verify real, published FISS course candidates without copying student data.
SELECT i.CODI_CURS, i.TITOL, a.URL, COUNT(*) AS qualifying_editions
FROM informacio i
INNER JOIN curs c ON c.CURS = i.CODI_CURS
INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE
WHERE i.ESTAT = 1 AND c.PUBLIC = 1 AND c.ESTAT = '1'
  AND c.FISS IS NOT NULL AND c.FISS <> ''
  AND c.ANY >= YEAR(CURRENT_DATE())
GROUP BY i.CODI_CURS, i.TITOL, a.URL ORDER BY i.TITOL;

-- Expected all FISS URLs are relative and below /cursos/.
-- Inspect any exceptions; never create a silent external redirect.
SELECT a.URL, i.CODI_CURS
FROM informacio i INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE
WHERE i.ESTAT = 1 AND a.URL NOT LIKE '/cursos/%'
  AND EXISTS (
    SELECT 1 FROM curs c WHERE c.CURS = i.CODI_CURS
      AND c.PUBLIC = 1 AND c.ESTAT = '1' AND c.FISS IS NOT NULL
      AND c.FISS <> '' AND c.ANY >= YEAR(CURRENT_DATE())
  );
