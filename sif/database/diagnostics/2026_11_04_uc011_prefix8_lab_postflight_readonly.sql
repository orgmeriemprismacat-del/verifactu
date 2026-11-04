-- UC-011 / PREFIX 8 / 2026-11-04 / POSTFLIGHT SELECT-ONLY
-- This script is for AFTER an explicitly approved prefix-eight run in a
-- disposable MySQL8.0.40 lab, or later for a separately authorized sif_dev
-- postflight. It MUST NOT be executed now: historical_invoice_legacy_coverage
-- does not yet exist on sif_dev. There is no CREATE/INSERT/UPDATE/ALTER/DELETE.
-- Every source is qualified as sif_dev: if using a lab clone, replace this
-- literal in a REVIEWED PRIVATE COPY, never in the canonical repository SQL.
-- The canonical MigrationRunner, not these aggregates, must verify indexes,
-- FKs, existing source SHA256 and complete ledger/trigger contracts.
-- Expected counts 63,977/58 are the operator's preflight snapshot, not
-- permission to assume a concurrent change is harmless.

-- [1] Technical-only row counts, no invoice or customer identities.
SELECT
  (SELECT COUNT(*) FROM sif_dev.factura
    WHERE ESTAT_FACTURA='HISTORICAL' AND SOURCE_CHANNEL='MIGRACIO'
  ) AS factures_historiques_existents,
  (SELECT COUNT(*) FROM sif_dev.fact_rels
    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  ) AS relacions_historiques_existents,
  (SELECT COUNT(*) FROM sif_dev.historical_invoice_legacy_coverage
  ) AS claims_totals,
  (SELECT COUNT(DISTINCT SOURCE_ID)
    FROM sif_dev.historical_invoice_legacy_coverage
  ) AS claims_origens_distints,
  (SELECT COUNT(DISTINCT UUID_FACTURA)
    FROM sif_dev.historical_invoice_legacy_coverage
  ) AS claims_factures_distintes;

-- [2] Unclaimed source, extraneous claim, or material mismatch is fatal.
SELECT
  (SELECT COUNT(*)
   FROM sif_dev.fact_rels fr
   WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
     AND NOT EXISTS (
       SELECT 1 FROM sif_dev.historical_invoice_legacy_coverage c
       WHERE c.SOURCE_TYPE=fr.SOURCE_TYPE AND c.SOURCE_ID=fr.SOURCE_ID
         AND CAST(c.UUID_FACTURA AS BINARY)=CAST(fr.UUID_FACTURA AS BINARY)
     )
  ) AS relacions_sense_claim_exacte,
  (SELECT COUNT(*)
   FROM sif_dev.historical_invoice_legacy_coverage c
   LEFT JOIN sif_dev.factura f ON f.UUID_FACTURA=c.UUID_FACTURA
   WHERE f.UUID_FACTURA IS NULL
      OR CAST(f.UUID_FACTURA AS BINARY)<>CAST(c.UUID_FACTURA AS BINARY)
      OR CAST(COALESCE(f.IDEMPOTENCY_KEY,'') AS BINARY)
         <>CAST(c.IDEMPOTENCY_KEY AS BINARY)
      OR CAST(COALESCE(c.SOURCE_TYPE,'') AS BINARY)
         <>CAST('HISTORIC_WEB_FACTURES' AS BINARY)
      OR c.SOURCE_ID<=0
      OR CAST(COALESCE(f.ESTAT_FACTURA,'') AS BINARY)<>CAST('HISTORICAL' AS BINARY)
      OR CAST(COALESCE(f.SOURCE_CHANNEL,'') AS BINARY)<>CAST('MIGRACIO' AS BINARY)
      OR CAST(COALESCE(f.ESTAT_AEAT,'') AS BINARY)<>CAST('NO_VERIFACTU' AS BINARY)
      OR NOT EXISTS (
        SELECT 1 FROM sif_dev.fact_rels fr
        WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
          AND fr.SOURCE_ID=c.SOURCE_ID
          AND CAST(fr.UUID_FACTURA AS BINARY)=CAST(c.UUID_FACTURA AS BINARY)
          AND CAST(fr.RELATION_TYPE AS BINARY)=CAST('HISTORIC_LINK' AS BINARY)
      )
  ) AS claims_incoherents;

-- [3] Canonical UC011 migration source hash and status. Full 66-row
-- baseline+prefix SHA verification belongs to MigrationRunner.
SELECT COUNT(*) AS entrades_claims_registrades,
       COALESCE(SUM(
         CAST(SHA256 AS BINARY)<>CAST(
           '04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7'
           AS BINARY)),0) AS hashes_uc011_incorrectes,
       (SELECT COUNT(*) FROM sif_dev.sif_schema_migration) AS ledger_total
FROM sif_dev.sif_schema_migration
WHERE CAST(MIGRATION_FILE AS BINARY)=CAST(
  '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql' AS BINARY);

-- [4] No historical claims should appear in the VeriFactu/AEAT fiscal
-- submission pipeline. Previous nonhistorical activity is not altered here.
SELECT
 (SELECT COUNT(*) FROM sif_dev.factura_registres fr
   JOIN sif_dev.historical_invoice_legacy_coverage c
     ON c.UUID_FACTURA=fr.UUID_FACTURA
 ) AS registres_aeat_d_historiques,
 (SELECT COUNT(*) FROM sif_dev.fiscal_queue q
   JOIN sif_dev.historical_invoice_legacy_coverage c
     ON c.UUID_FACTURA=q.UUID_FACTURA
 ) AS cua_aeat_d_historiques;

-- [5] Original R lineage should remain present and not be reissued.
SELECT COUNT(*) AS historics_R,
       COALESCE(SUM(EXISTS(
         SELECT 1 FROM sif_dev.factura_rectificacio rr
         WHERE rr.UUID_FACTURA_RECTIFICATIVA=r.UUID_FACTURA
       )),0) AS historics_R_amb_original
FROM sif_dev.factura r
WHERE r.ESTAT_FACTURA='HISTORICAL'
  AND r.SOURCE_CHANNEL='MIGRACIO' AND r.TIPUS_SERIE='R';

-- Conditions for the reviewed 04-Nov preflight baseline (provided the
-- physical source was unchanged while writers were quiesced):
-- [1] 63977,63977,63977,63977,63977;
-- [2] 0,0; [3] 1,0 and 66 total migrations;
-- [4] 0,0; [5] 143,143.
-- Any drift/error = STOP and reconcile, not manually fix ledger or claims.
-- Live application must also prove rerun/replay and exact preserved invoices.
