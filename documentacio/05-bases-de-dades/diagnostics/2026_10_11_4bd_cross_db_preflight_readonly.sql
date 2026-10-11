-- PrisMa / VeriFactu: comprovacions de ponts entre 4 BDs DEV
-- Fonts: exports phpMyAdmin 11/10/2026; MySQL 8.0.40.
-- EXCLUSIVAMENT LECTURA. No modifica cap fila ni cap esquema.
-- Requereix que sif_dev, intra_dev, web_dev i gestio_dev siguin accessibles a la mateixa connexio.
-- Un resultat >0 es una HIPOTESI A INVESTIGAR; pot ser historic, dada no migrada o circuit no habilitat.
-- Executeu en DEV amb credencials READ ONLY; per volum, revisar EXPLAIN abans de les JOINs.
-- No exporteu dades personals: aquestes consultes nomes tornen recomptes.

SELECT TABLE_SCHEMA, TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('sif_dev','intra_dev','web_dev','gestio_dev')
  AND TABLE_NAME IN ('factura_log','session_log','reg_pagament','notificacions','notificacions_usuaris','fact_rels','factura','factures')
ORDER BY TABLE_SCHEMA, TABLE_NAME;

SELECT 'WEB_FACT_RELS_UUID_NO_SIF' AS CHECK_CODE, COUNT(*) AS N
FROM web_dev.fact_rels w
LEFT JOIN sif_dev.factura s
  ON CAST(w.SIF_UUID_FACTURA AS BINARY) = CAST(s.UUID_FACTURA AS BINARY)
WHERE s.ID IS NULL;

SELECT 'SIF_FACT_RELS_INSCRIPCIO_NO_WEB' AS CHECK_CODE, COUNT(*) AS N
FROM sif_dev.fact_rels r
LEFT JOIN web_dev.inscripcions i ON i.ID = r.SOURCE_ID
WHERE UPPER(r.SOURCE_TYPE) = 'INSCRIPCIO'
  AND r.SOURCE_ID IS NOT NULL AND i.ID IS NULL;

SELECT 'INTRA_NOTIFICACIO_INCIDENT_NO_SIF' AS CHECK_CODE, COUNT(*) AS N
FROM intra_dev.notificacions n
LEFT JOIN sif_dev.errors_verifactu e
  ON CAST(n.UUID_INCIDENCIA_SIF AS BINARY) = CAST(e.UUID_INCIDENT AS BINARY)
WHERE n.UUID_INCIDENCIA_SIF IS NOT NULL AND e.ID IS NULL;

-- Avisos sense cap destinatari. No es necessàriament un error: cal regla de routing.
SELECT 'INTRA_NOTIFICACIO_SENSE_DESTINATARI' AS CHECK_CODE, COUNT(*) AS N
FROM intra_dev.notificacions n
LEFT JOIN intra_dev.notificacions_usuaris u ON u.NOTIFICACIO_ID = n.ID
WHERE u.NOTIFICACIO_ID IS NULL;

-- Les inscripcions poden precedir el pont d'emissio; cal classificar per flux.
SELECT 'WEB_INSC_FACT_REL_SENSE_PONT_WEB' AS CHECK_CODE, COUNT(*) AS N
FROM web_dev.inscripcions i
LEFT JOIN web_dev.fact_rels r ON r.FACTURA_RELACIONADA = i.FACTURA_RELACIONADA
WHERE i.FACTURA_RELACIONADA IS NOT NULL
  AND r.ID IS NULL;

SELECT 'INTRA_MOTIU_CANVI_ID_INSC_SENSE_WEB' AS CHECK_CODE, COUNT(*) AS N
FROM intra_dev.motiu_canvi m
LEFT JOIN web_dev.inscripcions i ON i.ID = m.ID_INSC
WHERE i.ID IS NULL;

SELECT 'INTRA_MOTIU_CANVI_DESTI_SENSE_WEB' AS CHECK_CODE, COUNT(*) AS N
FROM intra_dev.motiu_canvi m
LEFT JOIN web_dev.inscripcions i ON i.ID = m.ID_INSC_DESTI
WHERE m.ID_INSC_DESTI IS NOT NULL AND i.ID IS NULL;

-- No identifica equivalent fiscal: nomès mostra factures històriques sense grup del pont WEB.
SELECT 'GESTIO_FACTURES_FACT_REL_NO_PONT_WEB' AS CHECK_CODE, COUNT(*) AS N
FROM gestio_dev.factures g
LEFT JOIN web_dev.fact_rels r ON r.FACTURA_RELACIONADA = g.factura_relacionada
WHERE g.factura_relacionada IS NOT NULL AND r.ID IS NULL;

-- Una FACTURA_RELACIONADA pot agrupar diverses inscripcions i factures/rectificatives.
-- Per tant no convertir la cardinalitat en UNIQUE sense una decisió de negoci.
SELECT 'WEB_FACT_REL_AMB_MULTIPLES_UUID' AS CHECK_CODE, COUNT(*) AS N
FROM (
  SELECT FACTURA_RELACIONADA
  FROM web_dev.fact_rels
  GROUP BY FACTURA_RELACIONADA
  HAVING COUNT(DISTINCT SIF_UUID_FACTURA) > 1
) x;

SELECT 'SIF_FACTURA_HISTORICA_NO_VERIFACTU' AS CHECK_CODE, COUNT(*) AS N
FROM sif_dev.factura
WHERE ESTAT_AEAT = 'NO_VERIFACTU' AND ESTAT_FACTURA = 'HISTORICAL';

SELECT 'SIF_FACTURA_HISTORICA_AMB_AEAT_PENDENT' AS CHECK_CODE, COUNT(*) AS N
FROM sif_dev.factura
WHERE ESTAT_FACTURA = 'HISTORICAL' AND ESTAT_AEAT <> 'NO_VERIFACTU';

SELECT STATUS, COUNT(*) AS N
FROM sif_dev.notification_outbox
GROUP BY STATUS ORDER BY STATUS;

SELECT ESTAT, COUNT(*) AS N
FROM sif_dev.errors_verifactu
GROUP BY ESTAT ORDER BY ESTAT;

SELECT SYNC_STATE, COUNT(*) AS N
FROM web_dev.fact_rels
GROUP BY SYNC_STATE ORDER BY SYNC_STATE;

-- Confirmació física, no de dades reals ni flux funcional:
SELECT TABLE_SCHEMA, TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA IN ('sif_dev','intra_dev')
  AND REFERENCED_TABLE_NAME IS NOT NULL
  AND TABLE_NAME IN ('notificacions_usuaris','fact_rels','factura_rectificacio','payment_allocation')
ORDER BY TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;
