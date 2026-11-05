-- SELECT-only exact row counts; generated from the reviewed planned target inventory.
-- Execute only AFTER all selected structure is applied and with separate environment authorization.
-- Requires a consistent snapshot and reviewed writer quiescence; this SQL does not establish either.
-- A missing table is an error, never zero. Counts alone do not prove all data migrated or reconciled.
-- Empty runtime/policy tables may be correct; do not create records just to make these counts positive.
-- No USE, DDL, DML, seeds, ledger writes or fiscal activation.
SELECT 'gestio_dev.aobservacions' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`aobservacions`
UNION ALL
SELECT 'gestio_dev.bestretes' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`bestretes`
UNION ALL
SELECT 'gestio_dev.calendaris' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`calendaris`
UNION ALL
SELECT 'gestio_dev.cobraments' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`cobraments`
UNION ALL
SELECT 'gestio_dev.dates_cobraments' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`dates_cobraments`
UNION ALL
SELECT 'gestio_dev.estat' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`estat`
UNION ALL
SELECT 'gestio_dev.factures' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`factures`
UNION ALL
SELECT 'gestio_dev.informe_tutor' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`informe_tutor`
UNION ALL
SELECT 'gestio_dev.intranet' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`intranet`
UNION ALL
SELECT 'gestio_dev.legacy_facts_rels_snapshot' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`legacy_facts_rels_snapshot`
UNION ALL
SELECT 'gestio_dev.mailing_centres' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`mailing_centres`
UNION ALL
SELECT 'gestio_dev.mailing_trobades' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`mailing_trobades`
UNION ALL
SELECT 'gestio_dev.mesos' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`mesos`
UNION ALL
SELECT 'gestio_dev.revisio_tutor' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`revisio_tutor`
UNION ALL
SELECT 'gestio_dev.suspesos' AS target_table, COUNT(*) AS row_count FROM `gestio_dev`.`suspesos`;
