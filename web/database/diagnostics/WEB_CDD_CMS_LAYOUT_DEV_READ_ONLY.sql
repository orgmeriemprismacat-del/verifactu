-- WEB-DEV only. Read-only inspection of /competencia-digital CMS layout.
-- Run in phpMyAdmin after selecting web_dev. No UPDATE/INSERT/DDL.
SELECT DATABASE() AS database_selected,
       CASE WHEN DATABASE() = 'web_dev' THEN 'WEB_DEV_OK'
            ELSE 'WRONG_DATABASE_STOP' END AS environment_check;

-- One active row; CMS HTML is not exposed in this diagnostic.
SELECT a.URL, COUNT(p.ID) AS active_cms_pages,
       COUNT(co.ID) AS attached_content_rows,
       MAX(CHAR_LENGTH(co.CONTINGUT)) AS longest_content_chars,
       MAX(CASE WHEN LOCATE('<h1', LOWER(co.CONTINGUT)) > 0 THEN 1 ELSE 0 END) AS has_h1,
       MAX(CASE WHEN
         LOCATE(CONCAT('id=', CHAR(34), 'cdd', CHAR(34)), LOWER(co.CONTINGUT)) > 0 OR
         LOCATE(CONCAT('id=', CHAR(39), 'cdd', CHAR(39)), LOWER(co.CONTINGUT)) > 0
       THEN 1 ELSE 0 END) AS has_course_slot,
       MAX(CASE WHEN
         LOCATE(CONCAT('id=', CHAR(34), 'accord', CHAR(34)), LOWER(co.CONTINGUT)) > 0 OR
         LOCATE(CONCAT('id=', CHAR(39), 'accord', CHAR(39)), LOWER(co.CONTINGUT)) > 0
       THEN 1 ELSE 0 END) AS has_faq_slot,
       MAX(CASE WHEN LOCATE('https://www.prisma.cat/img/', co.CONTINGUT) > 0
       THEN 1 ELSE 0 END) AS uses_original_image_origin
FROM amigable a
LEFT JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1
LEFT JOIN contingut co ON co.ID = p.ID_CONTINGUT
WHERE a.URL = '/competencia-digital'
GROUP BY a.URL;

-- Academic-year course catalog and local image availability (no personal data).
SELECT c.CURS_ESCOLAR,
       COUNT(DISTINCT c.CURS) AS cdd_course_count,
       COUNT(DISTINCT CASE WHEN i.ESTAT=1 THEN c.CURS END) AS information_active_count,
       COUNT(DISTINCT CASE WHEN im.URL IS NULL OR im.URL = '' THEN c.CURS END) AS missing_image_url_courses,
       MIN(c.HORES) AS min_hours, MAX(c.HORES) AS max_hours
FROM curs c
INNER JOIN informacio i ON i.CODI_CURS = c.CURS
LEFT JOIN imatges im ON im.ID = i.ID_IMG_PERFIL
WHERE c.CDD <> 0 AND c.PUBLIC = 1 AND c.ESTAT = '1'
  AND c.CURS_ESCOLAR IN ('2025/2026','2026/2027')
GROUP BY c.CURS_ESCOLAR ORDER BY c.CURS_ESCOLAR DESC;

-- FAQ display source, without returning the answers.
SELECT TIPUS, COUNT(*) AS faq_rows,
       SUM(CASE WHEN PREGUNTA IS NULL OR TRIM(PREGUNTA) = ''
                 OR RESPOSTA IS NULL OR TRIM(RESPOSTA) = ''
                THEN 1 ELSE 0 END) AS invalid_rows
FROM faq WHERE TIPUS = 4
  AND (APARTAT = 0 OR APARTAT IS NULL) AND CURS = 'TOTS'
GROUP BY TIPUS;


-- Optional sources for full visual parity (preview and CDD-level badges).
-- Missing optional tables do not prevent the catalog from being displayed.
SELECT TABLE_NAME AS cdd_optional_content_table
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('videos', 'acredit_cdd', 'filtres', 'nivells', 'perfils', 'perfils_list')
ORDER BY TABLE_NAME;

-- Once videos is confirmed above, this separate query can identify missing
-- preview data without exposing descriptions or personal information:
-- SELECT COUNT(*) AS cdd_courses_with_video
-- FROM informacio i JOIN videos v ON v.ID = i.ID_VIDEO
-- WHERE i.ESTAT = 1 AND v.CODI REGEXP '^[A-Za-z0-9_-]{11}$';
