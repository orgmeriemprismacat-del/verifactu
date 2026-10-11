-- UC-011: postflight de les proves de migracio historica a sif_dev.
-- Només SELECT. No executa cap factura, cua ni operacio fiscal.
-- Criteris: HISTORICAL / NO_VERIFACTU / MIGRACIO.
-- Una factura importada només per a proves NO es pot donar per migrada a PROD.

SELECT DATABASE() AS selected_database,
       IF(DATABASE() = 'sif_dev', 'CORRECT_DEV', 'STOP_WRONG_DATABASE') AS database_gate;

SELECT ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL, COUNT(*) AS rows_found
FROM sif_dev.factura
WHERE SOURCE_CHANNEL = 'MIGRACIO' OR ESTAT_FACTURA = 'HISTORICAL'
GROUP BY ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
ORDER BY ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL;

-- Esperat: 0 files, si totes les historiques importades en DEV
-- tenen exactament els estats i el canal acordats.
SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
FROM sif_dev.factura
WHERE SOURCE_CHANNEL = 'MIGRACIO'
  AND (ESTAT_FACTURA <> 'HISTORICAL' OR ESTAT_AEAT <> 'NO_VERIFACTU');

-- Esperat: 0 files: cap registre fiscal ni element de cua per
-- la mera importacio historica.
SELECT f.UUID_FACTURA, f.NUM_VISIBLE,
       (SELECT COUNT(*) FROM sif_dev.factura_registres r
         WHERE r.UUID_FACTURA = f.UUID_FACTURA) AS fiscal_records,
       (SELECT COUNT(*) FROM sif_dev.fiscal_queue q
         WHERE q.UUID_FACTURA = f.UUID_FACTURA) AS queue_records
FROM sif_dev.factura f
WHERE f.ESTAT_FACTURA = 'HISTORICAL'
  AND (
    EXISTS(SELECT 1 FROM sif_dev.factura_registres r WHERE r.UUID_FACTURA = f.UUID_FACTURA)
    OR EXISTS(SELECT 1 FROM sif_dev.fiscal_queue q WHERE q.UUID_FACTURA = f.UUID_FACTURA)
  );

-- Documents historics de prova amb relacio d'origen identificable.
-- Esperat: cap factura migrada a la UC-011 sense aquesta correspondencia.
SELECT f.UUID_FACTURA, f.NUM_VISIBLE
FROM sif_dev.factura f
LEFT JOIN sif_dev.fact_rels fr
  ON fr.UUID_FACTURA = f.UUID_FACTURA
 AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
 AND fr.SOURCE_ID IS NOT NULL
WHERE f.ESTAT_FACTURA = 'HISTORICAL'
GROUP BY f.UUID_FACTURA, f.NUM_VISIBLE
HAVING COUNT(fr.ID) = 0;

-- Resum de relacions: no confondre un grup amb les seves inscripcions exactes.
SELECT f.NUM_VISIBLE,
       COUNT(DISTINCT CASE WHEN fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
             THEN fr.SOURCE_ID END) AS legacy_invoice_links,
       COUNT(DISTINCT CASE WHEN fr.SOURCE_TYPE = 'INSCRIPCIO'
             THEN fr.SOURCE_ID END) AS verified_enrollments,
       COUNT(DISTINCT fr.FACTURA_RELACIONADA) AS business_groups
FROM sif_dev.factura f
LEFT JOIN sif_dev.fact_rels fr ON fr.UUID_FACTURA = f.UUID_FACTURA
WHERE f.ESTAT_FACTURA = 'HISTORICAL'
GROUP BY f.UUID_FACTURA, f.NUM_VISIBLE
ORDER BY f.NUM_VISIBLE;

-- La validacio fiscal de la rectificativa, l'arxiu original i la
-- conciliacio amb GESTIO son passos separats. Aquesta consulta no
-- prova per si sola la custodia del PDF o el pagament.
