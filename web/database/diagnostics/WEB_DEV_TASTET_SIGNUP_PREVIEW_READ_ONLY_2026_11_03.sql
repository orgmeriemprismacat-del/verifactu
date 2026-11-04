-- WEB-DEV · Tastet: inspecció read-only de SEO i resum.
-- No executar ALTER, INSERT, UPDATE ni DELETE.
-- 1) Capçalera SEO: a /inscripcions/tastets/... pot faltar ID_OG
--    encara que hi hagi una fila del tastet actiu.
SELECT a.ID AS id_url, a.URL AS ruta, h.ID_META, h.ID_OG, h.ID_TWITTER, h.ID_CANONICA
FROM amigable a
LEFT JOIN head h ON h.ID_URL = a.ID
WHERE a.URL IN (
  '/inscripcions/tastets/conflicte-mediacio-escola',
  '/tastets/conflicte-mediacio-escola'
);

-- 2) Enllaç explícit d'un tastet actiu amb el seu curs original.
--    El modal scope=tastet només pot llegir cursos amb aquesta relació
--    i almenys una edició pública no anul·lada.
SELECT a.URL AS ruta_tastet, r.ESTAT AS estat_tastet,
       r.CURS_ORIG AS codi_curs_original, r.CODI_CURS AS codi_tastet,
       i.ID AS id_informacio, i.ESTAT AS informacio_publicada,
       c.PUBLIC AS edicio_publica, c.ESTAT AS estat_edicio,
       c.HORES AS hores
FROM reptes r
INNER JOIN amigable a ON a.ID = r.ID_URL
LEFT JOIN informacio i ON i.CODI_CURS = r.CURS_ORIG
LEFT JOIN curs c ON c.CURS = r.CURS_ORIG
WHERE a.URL = '/tastets/conflicte-mediacio-escola'
ORDER BY i.ID DESC
LIMIT 100;
