-- READ ONLY. Executar amb phpMyAdmin al servidor de GESTIO.
-- Dades historiques: no reproduir el NIF, rao social ni adreces.

-- DESAR COM: gestio_factures.csv
SELECT id AS LEGACY_ID, factura_relacionada AS FACTURA_RELACIONADA
FROM gestio_dev.factures ORDER BY id;

-- Metrica historica per any/tipus, sense identificacio personal.
SELECT any AS ANY_FACTURA, tipus AS TIPUS_LEGACY, COUNT(*) AS N
FROM gestio_dev.factures
GROUP BY any,tipus ORDER BY any,tipus;

-- Si factura_log no existeix en aquest servidor, cal revisar backups o altre host.
SELECT TABLE_SCHEMA,TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_NAME IN ('factura_log','session_log','reg_pagament')
ORDER BY TABLE_SCHEMA,TABLE_NAME;
