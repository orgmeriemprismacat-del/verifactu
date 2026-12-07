-- WEB-DEV · Diagnòstic d'imatges de tastets (només SELECT)
-- Copiar els URLs retornats i comprovar el fitxer real a htdocs/public/.
-- MySQL no pot verificar l'existència d'un JPG/WebP al sistema de fitxers.
SELECT
    r.TITOL AS tastet,
    a.URL AS ruta_tastet,
    r.ID_IMG_SMALL AS id_imatge_targeta,
    small.URL AS foto_targeta,
    r.ID_IMG_LARGE AS id_imatge_portada,
    largeimg.URL AS foto_portada,
    r.CURS_ORIG AS codi_curs_relacionat,
    i.TITOL AS titol_curs_relacionat,
    i.ID_IMG_SMALL AS id_imatge_curs,
    courseimg.URL AS foto_curs
FROM reptes r
INNER JOIN amigable a ON a.ID = r.ID_URL
LEFT JOIN imatges small ON small.ID = r.ID_IMG_SMALL
LEFT JOIN imatges largeimg ON largeimg.ID = r.ID_IMG_LARGE
LEFT JOIN informacio i ON i.CODI_CURS = r.CURS_ORIG AND i.ESTAT = 1
LEFT JOIN imatges courseimg ON courseimg.ID = i.ID_IMG_SMALL
WHERE r.ESTAT = 1
ORDER BY r.TITOL;

-- Revisar també el banner de /tastets:
SELECT p.VALOR AS id_imatge, im.URL, im.ALT, im.VERSIO
FROM params p
LEFT JOIN imatges im ON im.ID = p.VALOR
WHERE p.TIPUS = 'id-img-tastets'
  AND p.DATAI <= CURRENT_TIMESTAMP
  AND (p.DATAF IS NULL OR CURRENT_TIMESTAMP <= p.DATAF)
ORDER BY p.DATAI DESC;
