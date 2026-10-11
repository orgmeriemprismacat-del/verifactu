-- READ ONLY. Executar amb phpMyAdmin al servidor del SIF.
-- Cada SELECT genera un CSV independent amb el nom indicat; exportar capcaleres.
-- MAI afegir dades personals ni usar aquests resultats per escriure registres.

-- DESAR COM: sif_incidents.csv
SELECT ID AS SIF_INCIDENT_ID, UUID_INCIDENT,
       ESTAT AS SIF_INCIDENT_ESTAT, SEVERITY AS SIF_INCIDENT_SEVERITAT
FROM sif_dev.errors_verifactu ORDER BY ID;

-- DESAR COM: sif_factura.csv
SELECT UUID_FACTURA, TIPUS_FACTURA, ESTAT_FACTURA, ESTAT_AEAT
FROM sif_dev.factura ORDER BY ID;

-- DESAR COM: sif_fact_rels.csv
SELECT UUID_FACTURA, FACTURA_RELACIONADA, SOURCE_TYPE, SOURCE_ID
FROM sif_dev.fact_rels ORDER BY ID;

-- Determinar si el log fiscal historic existeix EN AQUEST servidor.
SELECT TABLE_SCHEMA, TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_NAME IN ('factura_log','session_log','reg_pagament')
ORDER BY TABLE_SCHEMA,TABLE_NAME;
