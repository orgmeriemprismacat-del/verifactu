-- SIF_DEV — verificacio POSTERIOR, nomes SELECT; no escritures.
-- Executar NOMES despres d'una importacio que hagi arribat al final.
-- Esperat: 60 registres de migracio, estat de cadena fiscal inicial
-- (ID 1, LAST_FISCAL_ORDER=0), i taules essencials disponibles.
-- Si falla algun criteri, NO executar codi SIF ni omplir la BD amb dades.

SELECT DATABASE() AS selected_schema,
       IF(DATABASE()='sif_dev','TARGET_OK','STOP_WRONG_DATABASE') AS target_gate;

SELECT COUNT(*) AS registered_migrations,
       IF(COUNT(*)=60,'MIGRATION_LEDGER_COUNT_PASS','STOP_MIGRATION_LEDGER_COUNT') AS ledger_gate
FROM `sif_dev`.`sif_schema_migration`;

SELECT MIGRATION_FILE, SHA256, APPLIED_AT
FROM `sif_dev`.`sif_schema_migration`
ORDER BY MIGRATION_FILE;

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='sif_dev'
  AND TABLE_NAME IN (
    'sif_schema_migration','factura','factura_linia','factura_registres',
    'factura_rectificacio','factura_documents','fact_rels',
    'fiscal_chain_state','fiscal_queue','errors_verifactu',
    'payment_transaction','payment_allocation','redsys_payment_intent',
    'sif_audit_event','invoice_before_payment_coverage',
    'sif_version','sif_version_state','sif_version_activation',
    'course_change_event','reconciliation_run','reconciliation_item'
  )
ORDER BY TABLE_NAME;

SELECT
  SUM(CASE WHEN TABLE_NAME = 'factura' THEN 1 ELSE 0 END) AS factura_present,
  SUM(CASE WHEN TABLE_NAME = 'fact_rels' THEN 1 ELSE 0 END) AS fact_rels_present,
  SUM(CASE WHEN TABLE_NAME = 'factura_registres' THEN 1 ELSE 0 END) AS fiscal_registres_present,
  SUM(CASE WHEN TABLE_NAME = 'fiscal_queue' THEN 1 ELSE 0 END) AS fiscal_queue_present,
  SUM(CASE WHEN TABLE_NAME = 'payment_transaction' THEN 1 ELSE 0 END) AS payments_present,
  SUM(CASE WHEN TABLE_NAME = 'invoice_before_payment_coverage' THEN 1 ELSE 0 END) AS coverage_present,
  SUM(CASE WHEN TABLE_NAME = 'sif_version_state' THEN 1 ELSE 0 END) AS version_state_present
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='sif_dev';

SELECT ID,LAST_FISCAL_ORDER,LAST_HASH
FROM `sif_dev`.`fiscal_chain_state`
WHERE ID=1;

SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev'
  AND TABLE_NAME IN ('factura','fact_rels','factura_rectificacio',
                     'reconciliation_run','reconciliation_item')
ORDER BY TABLE_NAME,ORDINAL_POSITION;

-- La integritat real del registre (SHA256 vs files originals) s'ha
-- de comprovar amb MigrationRunner::inspect() i els SQL canonics
-- en PHP; el recompte NO substitueix la validacio dels hashes.
