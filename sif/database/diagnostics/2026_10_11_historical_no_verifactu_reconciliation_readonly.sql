-- Diagnòstic SIF de factures històriques importades — EXCLUSIVAMENT SELECT.
-- UC-011 / PR #558 / issue #561 — 11/10/2026. NO EXECUTAT.
--
-- No connecta amb la font gestio (hosts poden ser diferents).
-- Fer aquesta comprovació separadament del diagnòstic gestio i comparar els
-- identificadors d'origen en una ETL autoritzada. No aplicar DDL ni DML.
-- La importació UC-011 ja usa HISTORICAL / NO_VERIFACTU; no introduir estats nous.
-- Executar només en entorn/còpia autoritzat amb compte de només lectura.

-- S01. Verificar l'esquema seleccionat i volum general de factures històriques.
SELECT DATABASE() AS sif_database;
SELECT f.`ESTAT_FACTURA`, f.`ESTAT_AEAT`, f.`SOURCE_CHANNEL`,
       COUNT(*) AS invoice_rows
FROM `factura` f
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
   OR f.`ESTAT_AEAT` = 'NO_VERIFACTU'
GROUP BY f.`ESTAT_FACTURA`, f.`ESTAT_AEAT`, f.`SOURCE_CHANNEL`
ORDER BY f.`ESTAT_FACTURA`, f.`ESTAT_AEAT`;

-- S02. Incoherències de classificació: han de quedar a 0 després d'una
-- migració històrica controlada. SOURCE_CHANNEL és indicatiu, no substitueix
-- les altres dues comprovacions.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`,
       f.`ESTAT_FACTURA`, f.`ESTAT_AEAT`, f.`SOURCE_CHANNEL`
FROM `factura` f
WHERE (f.`ESTAT_FACTURA` = 'HISTORICAL'
       AND f.`ESTAT_AEAT` <> 'NO_VERIFACTU')
   OR (f.`ESTAT_AEAT` = 'NO_VERIFACTU'
       AND f.`ESTAT_FACTURA` <> 'HISTORICAL')
ORDER BY f.`NUM_VISIBLE`;

-- S03. Cap històrica no hauria de tenir nous registres VERI*FACTU per
-- la seva mera migració. Qualsevol coincidència exigeix inspecció manual.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`,
       COUNT(DISTINCT r.`ID`) AS fiscal_record_rows,
       COUNT(DISTINCT q.`ID`) AS aeat_queue_rows
FROM `factura` f
LEFT JOIN `factura_registres` r ON r.`UUID_FACTURA` = f.`UUID_FACTURA`
LEFT JOIN `fiscal_queue` q ON q.`UUID_FACTURA` = f.`UUID_FACTURA`
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
GROUP BY f.`UUID_FACTURA`, f.`NUM_VISIBLE`
HAVING COUNT(DISTINCT r.`ID`) > 0 OR COUNT(DISTINCT q.`ID`) > 0
ORDER BY f.`NUM_VISIBLE`;

-- S04. Les capçaleres històriques han de tenir un enllaç de procedència
-- HISTORIC_WEB_FACTURES / source_id quan l'origen és gestio.factures.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`
FROM `factura` f
LEFT JOIN `fact_rels` fr
  ON fr.`UUID_FACTURA` = f.`UUID_FACTURA`
 AND fr.`SOURCE_TYPE` = 'HISTORIC_WEB_FACTURES'
 AND fr.`SOURCE_ID` IS NOT NULL
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
GROUP BY f.`UUID_FACTURA`, f.`NUM_VISIBLE`
HAVING COUNT(fr.`ID`) = 0
ORDER BY f.`NUM_VISIBLE`;

-- S05. Una mateixa PK de factura llegat no hauria d'apuntar a diverses
-- factures SIF. Es prioritza la correspondència original (no el grup).
SELECT fr.`SOURCE_ID` AS legacy_invoice_id,
       COUNT(DISTINCT fr.`UUID_FACTURA`) AS sif_document_count
FROM `fact_rels` fr
JOIN `factura` f
  ON f.`UUID_FACTURA` = fr.`UUID_FACTURA`
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
  AND fr.`SOURCE_TYPE` = 'HISTORIC_WEB_FACTURES'
  AND fr.`SOURCE_ID` IS NOT NULL
GROUP BY fr.`SOURCE_ID`
HAVING COUNT(DISTINCT fr.`UUID_FACTURA`) > 1
ORDER BY fr.`SOURCE_ID`;

-- S06. Relacions per document: matricules personals exactes i grups.
-- El fet que existeixi grup NO prova que cada matrícula consti al document.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`,
       COUNT(DISTINCT CASE WHEN fr.`SOURCE_TYPE` = 'HISTORIC_WEB_FACTURES'
             THEN fr.`SOURCE_ID` END) AS legacy_invoice_sources,
       COUNT(DISTINCT CASE WHEN fr.`SOURCE_TYPE` = 'INSCRIPCIO'
             THEN fr.`SOURCE_ID` END) AS explicit_enrollments,
       COUNT(DISTINCT fr.`FACTURA_RELACIONADA`) AS distinct_business_groups
FROM `factura` f
LEFT JOIN `fact_rels` fr ON fr.`UUID_FACTURA` = f.`UUID_FACTURA`
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
GROUP BY f.`UUID_FACTURA`, f.`NUM_VISIBLE`
ORDER BY f.`NUM_VISIBLE`;

-- S07. Històriques amb més d'un valor de grup: cal verificar si és un
-- únic document que agrupa diversos grups (legítim) o una correlació errònia.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`,
       COUNT(DISTINCT fr.`FACTURA_RELACIONADA`) AS distinct_groups
FROM `factura` f
JOIN `fact_rels` fr ON fr.`UUID_FACTURA` = f.`UUID_FACTURA`
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
GROUP BY f.`UUID_FACTURA`, f.`NUM_VISIBLE`
HAVING COUNT(DISTINCT fr.`FACTURA_RELACIONADA`) > 1
ORDER BY f.`NUM_VISIBLE`;

-- S08. Relació del camp ambigu E_FACT: no és una certificació que "factura
-- electrònica" signifiqui "emesa abans del cobrament". Mostrar incidències
-- sense inferir el significat correcte de cada cas.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`,
       f.`E_FACT` AS electronic_flag,
       f.`EMESA_ABANS_COBRAMENT` AS before_payment_flag
FROM `factura` f
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
  AND (f.`E_FACT` = 1 OR f.`EMESA_ABANS_COBRAMENT` = 1)
ORDER BY f.`NUM_VISIBLE`;

-- S09. Pot haver-hi assignacions econòmiques a una factura històrica, però
-- NO s'han de crear de manera fictícia per la importació d'un camp forma_pagament.
SELECT f.`UUID_FACTURA`, f.`NUM_VISIBLE`,
       COUNT(pa.`ID`) AS allocation_rows
FROM `factura` f
JOIN `payment_allocation` pa ON pa.`UUID_FACTURA` = f.`UUID_FACTURA`
WHERE f.`ESTAT_FACTURA` = 'HISTORICAL'
GROUP BY f.`UUID_FACTURA`, f.`NUM_VISIBLE`
ORDER BY f.`NUM_VISIBLE`;

-- Per tancar reconciliació cal també l'inventari gestio, documents privats,
-- permisos de lectura d'inscripció i proves UC-011. Aquest SQL no modifica res.
