-- UC-011 / GATE 0 / 2026-11-04
-- Només diagnòstic de sif_dev a phpMyAdmin. Cap DDL/DML ni permís fiscal.
-- Executar amb la BD sif_dev seleccionada. Si falten factura o fact_rels,
-- aturar: NO substituir ni crear taules manualment.
-- Compartir només resultats agregats; el SERVER_UUID és intern i no públic.
--
-- 1. Identitat del destí i versió de servidor.
SELECT
  DATABASE() AS esquema_seleccionat,
  VERSION() AS versio_mysql,
  @@server_uuid AS uuid_servidor,
  'READ_ONLY_NOT_AUTHORIZED_TO_IMPORT' AS estat_control;

-- 2. Inventari. Aquesta consulta no falla si manca una taula.
SELECT
  TABLE_NAME AS taula,
  TABLE_TYPE AS tipus,
  ENGINE AS motor
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'sif_dev'
  AND TABLE_NAME IN (
    'factura', 'factura_linia', 'fact_rels', 'factura_rectificacio',
    'payment_transaction', 'payment_allocation',
    'sif_schema_migration', 'historical_invoice_legacy_coverage'
  )
ORDER BY TABLE_NAME;

-- ATURAR aquí si falten 'factura' o 'fact_rels'.
-- 3. Població tècnica (no certifica original, cobrament ni titularitat).
SELECT
  (SELECT COUNT(*) FROM sif_dev.factura
    WHERE ESTAT_FACTURA='HISTORICAL' AND SOURCE_CHANNEL='MIGRACIO'
  ) AS factures_historical_migracio,
  (SELECT COUNT(*) FROM sif_dev.fact_rels
    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  ) AS files_vincle_historiques,
  (SELECT COUNT(DISTINCT SOURCE_ID) FROM sif_dev.fact_rels
    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  ) AS origens_distints,
  (SELECT COUNT(DISTINCT UUID_FACTURA) FROM sif_dev.fact_rels
    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  ) AS uuid_factures_distints,
  (SELECT COUNT(*) FROM sif_dev.factura
    WHERE ESTAT_FACTURA='HISTORICAL' AND SOURCE_CHANNEL='MIGRACIO'
       AND CAST(COALESCE(ESTAT_AEAT, '') AS BINARY)
           <> CAST('NO_VERIFACTU' AS BINARY)
  ) AS historic_aeat_incorrecte;

-- 4. Grups de bloqueig previs al backfill canònic.
SELECT
  (SELECT COUNT(*) FROM sif_dev.fact_rels
    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
      AND (SOURCE_ID IS NULL OR SOURCE_ID<=0)
  ) AS origens_invalids,
  (SELECT COUNT(*) FROM sif_dev.fact_rels
    WHERE UPPER(TRIM(SOURCE_TYPE))='HISTORIC_WEB_FACTURES'
      AND (CAST(SOURCE_TYPE AS BINARY)
             <> CAST('HISTORIC_WEB_FACTURES' AS BINARY)
        OR CAST(COALESCE(RELATION_TYPE,'') AS BINARY)
             <> CAST('HISTORIC_LINK' AS BINARY))
  ) AS tokens_no_canonics,
  (SELECT COUNT(*) FROM (
      SELECT SOURCE_ID FROM sif_dev.fact_rels
      WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
      GROUP BY SOURCE_ID HAVING COUNT(*)>1
  ) AS x) AS origens_amb_mes_dun_vincle,
  (SELECT COUNT(*) FROM (
      SELECT UUID_FACTURA FROM sif_dev.fact_rels
      WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
      GROUP BY UUID_FACTURA HAVING COUNT(DISTINCT SOURCE_ID)>1
  ) AS y) AS uuid_amb_mes_dun_origen,
  (SELECT COUNT(*) FROM sif_dev.fact_rels fr
    LEFT JOIN sif_dev.factura f ON f.UUID_FACTURA=fr.UUID_FACTURA
    WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
      AND (f.UUID_FACTURA IS NULL
        OR CAST(fr.UUID_FACTURA AS BINARY)<>CAST(f.UUID_FACTURA AS BINARY)
        OR CAST(COALESCE(f.ESTAT_FACTURA,'') AS BINARY)
             <> CAST('HISTORICAL' AS BINARY)
        OR CAST(COALESCE(f.SOURCE_CHANNEL,'') AS BINARY)
             <> CAST('MIGRACIO' AS BINARY)
        OR CAST(COALESCE(f.ESTAT_AEAT,'') AS BINARY)
             <> CAST('NO_VERIFACTU' AS BINARY))
  ) AS relacions_sense_objecte_historic_valid;

-- 5. El ledger i els claims només es consulten EN UNA SEGONA FASE,
-- després de comprovar que les dues taules existeixen i en quina situació
-- estan. NO executar 2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql
-- directament a phpMyAdmin: la via canònica inclou MigrationRunner, guards,
-- SHA de la migració, bloquejos/rollback/recovery i postflight.
-- GATE 0 net = continuar el diagnòstic; mai GO automàtic de factures.
