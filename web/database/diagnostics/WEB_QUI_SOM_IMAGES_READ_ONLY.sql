-- Diagnòstic de només lectura per a WEB-DEV. Executar a web_dev des de phpMyAdmin.
-- No escriu dades ni consulta PAY/SIF.
SELECT DATABASE() AS base_actual,
       CASE WHEN DATABASE() = 'web_dev' THEN 'OK_WEB_DEV' ELSE 'BASE_INCORRECTA_NO_CONTINUAR' END AS estat_entorn;

SELECT a.URL, p.ID AS ID_PAGINA, p.ESTAT, p.ID_CONTINGUT,
       CHAR_LENGTH(c.CONTINGUT) AS mida_html,
       (CHAR_LENGTH(LOWER(c.CONTINGUT)) -
        CHAR_LENGTH(REPLACE(LOWER(c.CONTINGUT), '<img', ''))) / 4 AS imatges_html,
       (LOWER(c.CONTINGUT) LIKE '%<picture%') AS utilitza_picture,
       (LOWER(c.CONTINGUT) LIKE '%data-src%') AS utilitza_lazysizes,
       (LOWER(c.CONTINGUT) LIKE '%www.prisma.cat/img/%') AS te_urls_www,
       (LOWER(c.CONTINGUT) LIKE '%background-image%') AS te_fons_css
FROM amigable a
JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1
JOIN contingut c ON c.ID = p.ID_CONTINGUT
WHERE a.URL = '/qui-som';
