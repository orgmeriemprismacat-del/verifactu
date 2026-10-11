-- PrisMa · Auditoria de ponts de factura (quatre BDs DEV)
-- 2026-10-11 / READ ONLY: no CREATE/ALTER/UPDATE/DELETE, cap factura reemesa.
-- Comprovar permisos de SELECT sobre les quatre BDs, i executar en DEV.
-- Les JOINs de factures històriques són indicis, mai prova d'identitat fiscal.
-- Cap resultat numèric s'ha executat ni verificat per l'assistent.

-- 1) Les taules legacy factura_log / session_log / reg_pagament poden viure
--    en altres bases no exportades. No assumir que no hi ha històric.
SELECT TABLE_SCHEMA,TABLE_NAME,TABLE_ROWS
FROM information_schema.TABLES
WHERE TABLE_NAME IN ('factura_log','session_log','reg_pagament')
ORDER BY TABLE_SCHEMA,TABLE_NAME;

-- 2) Resum físic de ponts i orígens; només comptatges.
SELECT 'web.fact_rels' AS ENTITAT, COUNT(*) AS N FROM web_dev.fact_rels
UNION ALL
SELECT 'sif.fact_rels', COUNT(*) FROM sif_dev.fact_rels
UNION ALL
SELECT 'sif.factura', COUNT(*) FROM sif_dev.factura
UNION ALL
SELECT 'gestio.factures', COUNT(*) FROM gestio_dev.factures;

-- 3) Una mateixa factura_relacionada pot abastar moltes inscripcions.
--    Aquest resultat NO justifica una clau única per grup.
SELECT COUNT(*) AS GRUPS_AMB_DIVERSES_INSCRIPCIONS
FROM (
    SELECT FACTURA_RELACIONADA
    FROM web_dev.inscripcions
    WHERE FACTURA_RELACIONADA IS NOT NULL
    GROUP BY FACTURA_RELACIONADA
    HAVING COUNT(DISTINCT ID) > 1
) agrupades;

-- 4) Pont WEB -> factura SIF orfe.
SELECT COUNT(*) AS WEB_UUID_SENSE_FACTURA_SIF
FROM web_dev.fact_rels w
LEFT JOIN sif_dev.factura f
  ON f.UUID_FACTURA = w.SIF_UUID_FACTURA COLLATE utf8mb4_unicode_ci
WHERE f.ID IS NULL;

-- 5) Pont WEB -> origen SIF, amb mateixa factura_relacionada i UUID.
--    Es valida que s'ha anotat el vincle en tots dos sistemes; una
--    factura manual pot requerir un contracte específic.
SELECT COUNT(*) AS WEB_SENSE_RELACIO_SIF_MATCH
FROM web_dev.fact_rels w
LEFT JOIN sif_dev.fact_rels sr
  ON sr.FACTURA_RELACIONADA = w.FACTURA_RELACIONADA
 AND sr.UUID_FACTURA = w.SIF_UUID_FACTURA COLLATE utf8mb4_unicode_ci
WHERE sr.ID IS NULL;

-- 6) Parella exacta repetida a WEB: normalment una sola relació de grup
--    i document hauria de ser suficient encara que hi hagi N inscripcions.
SELECT COUNT(*) AS PARELLES_DUPLICADES
FROM (
    SELECT FACTURA_RELACIONADA,SIF_UUID_FACTURA
    FROM web_dev.fact_rels
    GROUP BY FACTURA_RELACIONADA,SIF_UUID_FACTURA
    HAVING COUNT(*) > 1
) x;

-- 7) Inscripcions d'origen SIF que ja no tenen fila WEB.
SELECT COUNT(*) AS ORIGENS_INSCRIPCIO_SIF_ORFES
FROM sif_dev.fact_rels sr
LEFT JOIN web_dev.inscripcions i ON i.ID = sr.SOURCE_ID
WHERE sr.SOURCE_TYPE = 'INSCRIPCIO'
  AND sr.SOURCE_ID IS NOT NULL
  AND i.ID IS NULL;

-- 8) Origen inscripció existent però grup fiscal discrepant.
SELECT COUNT(*) AS ORIGENS_GRUP_DISCREPANT
FROM sif_dev.fact_rels sr
INNER JOIN web_dev.inscripcions i ON i.ID = sr.SOURCE_ID
WHERE sr.SOURCE_TYPE = 'INSCRIPCIO'
  AND sr.FACTURA_RELACIONADA IS NOT NULL
  AND i.FACTURA_RELACIONADA IS NOT NULL
  AND sr.FACTURA_RELACIONADA <> i.FACTURA_RELACIONADA;

-- 9) Factura relacionda SIF sense origen INSCRIPCIO no és sempre error:
--    REGAL, PACK, GRUP, USOC i manual poden fer servir altres source types.
SELECT sr.SOURCE_TYPE,COUNT(*) AS N
FROM sif_dev.fact_rels sr
GROUP BY sr.SOURCE_TYPE
ORDER BY N DESC;

-- 10) Classificació documental: R* = rectificativa, F* = ordinària.
--     Tipus web no coincidents han de passar a revisió funcional.
SELECT
    f.TIPUS_FACTURA,
    w.TIPUS_DOCUMENT,
    COUNT(*) AS N
FROM web_dev.fact_rels w
JOIN sif_dev.factura f
  ON f.UUID_FACTURA = w.SIF_UUID_FACTURA COLLATE utf8mb4_unicode_ci
GROUP BY f.TIPUS_FACTURA,w.TIPUS_DOCUMENT
ORDER BY f.TIPUS_FACTURA,w.TIPUS_DOCUMENT;

-- 11) Les factures històriques importades no s'envien retroactivament a AEAT.
SELECT ESTAT_FACTURA,ESTAT_AEAT,COUNT(*) AS N
FROM sif_dev.factura
WHERE ESTAT_FACTURA = 'HISTORICAL' OR ESTAT_AEAT = 'NO_VERIFACTU'
GROUP BY ESTAT_FACTURA,ESTAT_AEAT;

-- 12) Comparació per factura_relacionada amb GESTIO: no fer JOIN només
--     pel número ni deduir equivalència del primer registre trobat.
SELECT COUNT(*) AS FACTURES_GESTIO_AMB_GRUP_SENSE_PONT_WEB
FROM gestio_dev.factures g
LEFT JOIN web_dev.fact_rels w
  ON w.FACTURA_RELACIONADA = g.factura_relacionada
WHERE g.factura_relacionada IS NOT NULL AND w.ID IS NULL;

-- 13) Estadístiques de múltiples documents per grup.
SELECT COUNT(*) AS GRUPS_AMB_MULTIPLES_DOCUMENTS
FROM (
    SELECT FACTURA_RELACIONADA
    FROM web_dev.fact_rels
    GROUP BY FACTURA_RELACIONADA
    HAVING COUNT(DISTINCT SIF_UUID_FACTURA) > 1
) x;

-- 14) Verifica referència de la factura en tres capes per grup.
--     No és un JOIN a factures històriques per sèrie/número:
--     aquests camps requereixen mapping semàntic separat.
SELECT COUNT(*) AS GRUPS_SIF_SENSE_WEB
FROM (
    SELECT DISTINCT FACTURA_RELACIONADA,UUID_FACTURA
    FROM sif_dev.fact_rels
    WHERE FACTURA_RELACIONADA IS NOT NULL
) sr
LEFT JOIN web_dev.fact_rels w
  ON w.FACTURA_RELACIONADA = sr.FACTURA_RELACIONADA
 AND w.SIF_UUID_FACTURA = sr.UUID_FACTURA COLLATE utf8mb4_unicode_ci
WHERE w.ID IS NULL;

-- 15) Cobertura d'auditoria de la migració del llegat, sense mostrar PII.
SELECT ACTION,RESULT,COUNT(*) AS N
FROM sif_dev.sif_audit_event
WHERE ACTION = 'IMPORT_HISTORICAL_INVOICE'
GROUP BY ACTION,RESULT;
