-- WEB PROD -> WEB_DEV + GESTIO_DEV: postflight NOMES LECTURA.
-- Executar a phpMyAdmin al servidor DEV (MySQL 8).
-- No modifica cap taula ni cap fila; NO compara per si sol les dades de PROD.
-- L'eina de copia ja valida recomptes per cada taula copiada.
SELECT TABLE_SCHEMA, COUNT(*) AS table_count
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','gestio_dev')
  AND TABLE_TYPE='BASE TABLE'
GROUP BY TABLE_SCHEMA
ORDER BY TABLE_SCHEMA;

-- Esperats: web_dev 66 taules, gestio_dev 15 inclosa staging.
SELECT
  (SELECT COUNT(*) FROM web_dev.inscripcions) AS web_dev_inscripcions,
  (SELECT COUNT(*) FROM web_dev.mailing) AS web_dev_mailing,
  (SELECT COUNT(*) FROM gestio_dev.factures) AS gestio_dev_legacy_factures,
  (SELECT COUNT(*) FROM gestio_dev.legacy_facts_rels_snapshot) AS gestio_dev_legacy_invoice_links,
  (SELECT COUNT(*) FROM web_dev.fact_rels) AS new_web_fact_rels_expected_zero_until_sif_sync;

-- Factures antigues de GESTIO_DEV amb identitat de document però sense
-- cap relacio a la copia antiga de facts_rels. Revisar sense modificar.
SELECT f.id AS legacy_id,
       f.num AS old_visible_number,
       f.tipus AS old_series,
       f.`any` AS old_year,
       f.ordre AS old_order,
       f.entitat AS old_issuer
FROM gestio_dev.factures f
LEFT JOIN gestio_dev.legacy_facts_rels_snapshot fr
  ON fr.TIPUS = f.tipus
 AND fr.`ANY` = f.`any`
 AND fr.ORDRE = f.ordre
 AND fr.ENTITAT = f.entitat
WHERE fr.ID IS NULL
ORDER BY f.id;

-- Distribucio d'estats de la relacio de factures de WEB PROD.
-- NO equival automàticament al seu estat fiscal en el SIF.
SELECT ESTAT, COUNT(*) AS relation_rows
FROM gestio_dev.legacy_facts_rels_snapshot
GROUP BY ESTAT
ORDER BY ESTAT;

-- Factura relacionada a una inscripcio no prova que TOTES les factures
-- del mateix grup cobreixin la matrícula. Fer un enllaç concret per UUID.
SELECT COUNT(*) AS enrollments_with_business_invoice_group
FROM web_dev.inscripcions
WHERE FACTURA_RELACIONADA IS NOT NULL;
