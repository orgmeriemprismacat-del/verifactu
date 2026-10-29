-- UC-011 · Post-snapshot repair of ONLY historical_invoice_legacy_coverage.
-- PREPARED, NOT EXECUTED. This is DATA repair, NOT a schema migration.
-- Intended after a reviewed snapshot replay or a verified partial historical
-- import. Not part of sif/database/migrations and NEVER run by MigrationRunner.
--
-- No invoices, fiscal numbers, AEAT rows, hashes, payments, balances, PDF jobs,
-- WEB links or fiscal states are created/changed by this file.
-- Mandatory: export the companion SIF readonly preflight, reconcile ALL
-- discrepancies (including duplicate origins), backup, and stop writers.
-- Use STRICT_ALL_TABLES with FK/UNIQUE checks active; invalid NULL fiscal
-- states or missing idempotency must fail the whole insert, not be skipped.
-- The operator must set the following variable in the SAME phpMyAdmin SQL
-- execution/session, only after explicit authorization:
-- SET @UC011_CLAIMS_REPAIR_APPROVED = 'APPROVE_ONLY_HISTORICAL_CLAIMS_DEV';
-- This file deliberately does NOT set it. Default execution inserts ZERO rows.
--
-- Distinct SOURCE_ID is not an invoice identity unless exactly one canonical
-- HISTORIC_WEB_FACTURES/HISTORIC_LINK row points to a HISTORICAL/NO_VERIFACTU
-- invoice issued through MIGRACIO. Ambiguities block the ENTIRE batch.
START TRANSACTION;

INSERT INTO historical_invoice_legacy_coverage
  (SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY)
SELECT
  'HISTORIC_WEB_FACTURES', fr.SOURCE_ID, fr.UUID_FACTURA, f.IDEMPOTENCY_KEY
FROM fact_rels AS fr
INNER JOIN factura AS f
  ON f.UUID_FACTURA = fr.UUID_FACTURA
WHERE DATABASE() = 'sif_dev'
  AND @UC011_CLAIMS_REPAIR_APPROVED = 'APPROVE_ONLY_HISTORICAL_CLAIMS_DEV'
  AND FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) > 0
  AND @@SESSION.foreign_key_checks = 1
  AND @@SESSION.unique_checks = 1
  AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  AND fr.RELATION_TYPE = 'HISTORIC_LINK'
  AND fr.SOURCE_ID > 0
  AND f.ESTAT_FACTURA = 'HISTORICAL'
  AND f.ESTAT_AEAT = 'NO_VERIFACTU'
  AND f.SOURCE_CHANNEL = 'MIGRACIO'
  AND f.IDEMPOTENCY_KEY IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM historical_invoice_legacy_coverage AS c
    WHERE c.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
      AND c.SOURCE_ID = fr.SOURCE_ID
  )
  -- Never partially import a set with invalid legacy origins/classification.
  AND NOT EXISTS (
    SELECT 1
    FROM fact_rels AS r
    LEFT JOIN factura AS rf ON rf.UUID_FACTURA = r.UUID_FACTURA
    WHERE UPPER(TRIM(r.SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES'
      AND (
        CAST(r.SOURCE_TYPE AS BINARY) <> CAST('HISTORIC_WEB_FACTURES' AS BINARY)
        OR CAST(r.RELATION_TYPE AS BINARY) <> CAST('HISTORIC_LINK' AS BINARY)
        OR r.SOURCE_ID IS NULL OR r.SOURCE_ID <= 0
        OR rf.UUID_FACTURA IS NULL
        OR NOT (rf.ESTAT_FACTURA <=> 'HISTORICAL')
        OR NOT (rf.ESTAT_AEAT <=> 'NO_VERIFACTU')
        OR NOT (rf.SOURCE_CHANNEL <=> 'MIGRACIO')
        OR rf.IDEMPOTENCY_KEY IS NULL
      )
  )
  -- Two rows for the same legacy source require human review, even if their
  -- UUIDs are equal; never silently apply DISTINCT.
  AND NOT EXISTS (
    SELECT 1 FROM fact_rels AS r
    WHERE r.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
    GROUP BY r.SOURCE_ID HAVING COUNT(*) > 1
  )
  AND NOT EXISTS (
    SELECT 1 FROM fact_rels AS r
    WHERE r.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
    GROUP BY r.UUID_FACTURA HAVING COUNT(DISTINCT r.SOURCE_ID) > 1
  )
  -- Never skip a conflicted existing claim under a different source.
  AND NOT EXISTS (
    SELECT 1
    FROM historical_invoice_legacy_coverage AS c
    LEFT JOIN factura AS cf ON cf.UUID_FACTURA = c.UUID_FACTURA
    LEFT JOIN fact_rels AS cr
      ON cr.SOURCE_TYPE = c.SOURCE_TYPE
     AND cr.SOURCE_ID = c.SOURCE_ID
     AND cr.UUID_FACTURA = c.UUID_FACTURA
     AND cr.RELATION_TYPE = 'HISTORIC_LINK'
    WHERE c.SOURCE_TYPE <> 'HISTORIC_WEB_FACTURES'
       OR cf.UUID_FACTURA IS NULL
       OR cf.IDEMPOTENCY_KEY IS NULL OR c.IDEMPOTENCY_KEY IS NULL
       OR NOT (cf.IDEMPOTENCY_KEY <=> c.IDEMPOTENCY_KEY)
       OR NOT (cf.ESTAT_FACTURA <=> 'HISTORICAL')
       OR NOT (cf.ESTAT_AEAT <=> 'NO_VERIFACTU')
       OR NOT (cf.SOURCE_CHANNEL <=> 'MIGRACIO')
       OR cr.ID IS NULL
  );

-- Inspect ROW_COUNT() in the same session; absence of new rows is not PASS.
SELECT ROW_COUNT() AS historical_claims_inserted_this_execution;
COMMIT;

-- Postflight (read-only): expected zero missing claims and zero mismatches.
SELECT COUNT(*) AS unclaimed_legacy_origin_rows
FROM fact_rels AS fr
WHERE fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  AND NOT EXISTS (
    SELECT 1 FROM historical_invoice_legacy_coverage AS c
    WHERE c.SOURCE_TYPE = fr.SOURCE_TYPE AND c.SOURCE_ID = fr.SOURCE_ID
      AND c.UUID_FACTURA = fr.UUID_FACTURA
  );
