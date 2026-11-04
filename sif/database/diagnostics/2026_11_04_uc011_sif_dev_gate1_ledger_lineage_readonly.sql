-- UC-011 GATE 1 / 2026-11-04 / SELECT-ONLY / sif_dev / MySQL 8.0.40
-- Execute in phpMyAdmin with sif_dev selected and a SELECT-only account.
-- NEVER run the historical_invoice_legacy_coverage CREATE / INSERT manually.
-- The claim table was absent in GATE 0. Do not query it until the canonical
-- MigrationRunner has applied and qualified the relevant schema migration.
-- Return only aggregate rows / migration file names. No invoices or NIFs.
-- Any failed SELECT is REVIEW/STOP, NEVER interpret it as a clean zero.
-- This is diagnostic evidence only, not an authorization to execute writes.

-- [1] The SIF migration ledger is confirmed present in GATE 0.
-- Identify any collision/previous attempt for the canonical UC-011 migration.
-- The SHA shown here is the immutable original SQL source hash pinned in
-- HistoricalInvoiceIdentityMigrationRecoveryGuard::SOURCE_SHA256.
SELECT
  CASE
    WHEN COUNT(*) = 0 THEN 'NOT_APPLIED'
    WHEN COUNT(*) = 1 AND
      CAST(MAX(SHA256) AS BINARY) =
      CAST('04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7' AS BINARY)
      THEN 'LEDGER_PRESENT_CORRECT_SHA_BUT_CLAIM_TABLE_ABSENT_REVIEW'
    ELSE 'LEDGER_CONFLICT_OR_SOURCE_DRIFT_STOP'
  END AS uc011_claim_ledger_status,
  COUNT(*) AS ledger_records
FROM sif_dev.sif_schema_migration
WHERE CAST(MIGRATION_FILE AS BINARY) =
  CAST('2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql' AS BINARY);

-- [2] The eight canonical prefix names, IN ORDER, not just the UC-011 file.
-- A missing row = pending, NOT permission to apply that file directly.
WITH prefix8(seq, migration_file) AS (
  SELECT 1, '2026_10_02_000033_allow_usoc_course_change_execution.sql'
  UNION ALL SELECT 2, '2026_10_04_000001_harden_uc010_version_governance.sql'
  UNION ALL SELECT 3, '2026_10_04_000002_harden_uc010_singleton_state.sql'
  UNION ALL SELECT 4, '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql'
  UNION ALL SELECT 5, '2026_10_08_000001_add_aeat_attempt_release_id.sql'
  UNION ALL SELECT 6, '2026_10_08_000001_add_debt_claim_case.sql'
  UNION ALL SELECT 7, '2026_10_08_000001_guard_active_usoc_course_change.sql'
  UNION ALL SELECT 8, '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'
)
SELECT p.seq, p.migration_file,
  CASE WHEN l.MIGRATION_FILE IS NULL THEN 'PENDING_OR_NOT_REGISTERED'
       ELSE 'LEDGER_ROW_PRESENT_SHA_NOT_YET_FULLY_QUALIFIED' END AS estat,
  CASE WHEN p.seq = 8 AND l.MIGRATION_FILE IS NOT NULL
       AND CAST(l.SHA256 AS BINARY) <>
          CAST('04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7' AS BINARY)
       THEN 'HASH_CONFLICT_STOP'
       WHEN p.seq = 8 AND l.MIGRATION_FILE IS NOT NULL
       THEN 'SHA_UC011_MATCH'
       ELSE 'VERIFY_BY_CANONICAL_RUNNER' END AS revisio_sha
FROM prefix8 AS p
LEFT JOIN sif_dev.sif_schema_migration AS l
  ON CAST(l.MIGRATION_FILE AS BINARY) = CAST(p.migration_file AS BINARY)
ORDER BY p.seq;

-- [3] Verify minimum columns before executing the detailed 13 tests.
-- Zero rows means all listed columns exist, NOT full physical compatibility.
WITH required(table_name, column_name) AS (
  SELECT 'factura', 'UUID_FACTURA'
  UNION ALL SELECT 'factura', 'IDEMPOTENCY_KEY'
  UNION ALL SELECT 'factura', 'ESTAT_FACTURA'
  UNION ALL SELECT 'factura', 'SOURCE_CHANNEL'
  UNION ALL SELECT 'factura', 'ESTAT_AEAT'
  UNION ALL SELECT 'factura', 'TIPUS_SERIE'
  UNION ALL SELECT 'factura', 'TIPUS_FACTURA'
  UNION ALL SELECT 'fact_rels', 'UUID_FACTURA'
  UNION ALL SELECT 'fact_rels', 'SOURCE_TYPE'
  UNION ALL SELECT 'fact_rels', 'SOURCE_ID'
  UNION ALL SELECT 'fact_rels', 'RELATION_TYPE'
  UNION ALL SELECT 'factura_linia', 'UUID_FACTURA'
  UNION ALL SELECT 'factura_linia', 'SOURCE_TYPE'
  UNION ALL SELECT 'factura_linia', 'SOURCE_ID'
  UNION ALL SELECT 'factura_rectificacio', 'UUID_FACTURA_RECTIFICATIVA'
  UNION ALL SELECT 'factura_rectificacio', 'UUID_FACTURA_RECTIFICADA'
  UNION ALL SELECT 'factura_rectificacio', 'MODE_RECTIFICACIO'
  UNION ALL SELECT 'factura_rectificacio', 'MOTIU'
  UNION ALL SELECT 'sif_schema_migration', 'MIGRATION_FILE'
  UNION ALL SELECT 'sif_schema_migration', 'SHA256'
)
SELECT r.table_name, r.column_name, 'MISSING_REQUIRED_COLUMN_STOP' AS estat
FROM required AS r
LEFT JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA = 'sif_dev'
 AND CAST(c.TABLE_NAME AS BINARY) = CAST(r.table_name AS BINARY)
 AND CAST(c.COLUMN_NAME AS BINARY) = CAST(r.column_name AS BINARY)
WHERE c.COLUMN_NAME IS NULL
ORDER BY r.table_name, r.column_name;

-- [4] Thirteen canonical PRE-BACKFILL families in owner preflight #1515.
-- All 13 values must be integer zero. This is a preflight aggregate only:
-- the recovery guard and MigrationRunner still require physical/schema
-- qualification, trigger visibility, a valid SHA ledger and a fresh plan.
SELECT 'invalid_source_id' AS control, COUNT(*) AS valor
FROM sif_dev.fact_rels WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  AND (SOURCE_ID IS NULL OR SOURCE_ID <= 0)
UNION ALL
SELECT 'invalid_relation_type', COUNT(*)
FROM sif_dev.fact_rels WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  AND COALESCE(RELATION_TYPE, '') <> 'HISTORIC_LINK'
UNION ALL
SELECT 'noncanonical_historical_relation_tokens', COUNT(*)
FROM sif_dev.fact_rels AS fr
WHERE UPPER(TRIM(fr.SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES'
  AND (CAST(fr.SOURCE_TYPE AS BINARY) <> CAST('HISTORIC_WEB_FACTURES' AS BINARY)
    OR fr.RELATION_TYPE IS NULL
    OR CAST(fr.RELATION_TYPE AS BINARY) <> CAST('HISTORIC_LINK' AS BINARY))
UNION ALL
SELECT 'noncanonical_historical_line_tokens', COUNT(*)
FROM sif_dev.factura_linia AS l
JOIN sif_dev.factura AS f ON f.UUID_FACTURA = l.UUID_FACTURA
WHERE f.ESTAT_FACTURA = 'HISTORICAL' AND f.SOURCE_CHANNEL = 'MIGRACIO'
  AND UPPER(TRIM(l.SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES'
  AND CAST(l.SOURCE_TYPE AS BINARY) <> CAST('HISTORIC_WEB_FACTURES' AS BINARY)
UNION ALL
SELECT 'historical_line_source_mismatch_present', EXISTS (
  SELECT 1 FROM sif_dev.factura_linia AS l
  JOIN sif_dev.factura AS f ON f.UUID_FACTURA = l.UUID_FACTURA
  WHERE f.ESTAT_FACTURA = 'HISTORICAL' AND f.SOURCE_CHANNEL = 'MIGRACIO'
    AND UPPER(TRIM(l.SOURCE_TYPE)) = 'HISTORIC_WEB_FACTURES'
    AND (l.SOURCE_ID IS NULL OR l.SOURCE_ID <= 0 OR NOT EXISTS (
      SELECT 1 FROM sif_dev.fact_rels AS fr
      WHERE fr.UUID_FACTURA = l.UUID_FACTURA
        AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
        AND fr.RELATION_TYPE = 'HISTORIC_LINK'
        AND fr.SOURCE_ID = l.SOURCE_ID))
)
UNION ALL
SELECT 'historical_r_without_lineage_present', EXISTS (
  SELECT 1 FROM sif_dev.factura AS r
  WHERE r.ESTAT_FACTURA = 'HISTORICAL'
    AND r.SOURCE_CHANNEL = 'MIGRACIO' AND r.TIPUS_SERIE = 'R'
    AND NOT EXISTS (
      SELECT 1 FROM sif_dev.factura_rectificacio AS rr
      WHERE rr.UUID_FACTURA_RECTIFICATIVA = r.UUID_FACTURA)
)
UNION ALL
SELECT 'historical_r_lineage_inconsistent_present', EXISTS (
  SELECT 1 FROM sif_dev.factura_rectificacio AS rr
  JOIN sif_dev.factura AS r ON r.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICATIVA
  LEFT JOIN sif_dev.factura AS original
    ON original.UUID_FACTURA = rr.UUID_FACTURA_RECTIFICADA
  WHERE r.ESTAT_FACTURA = 'HISTORICAL'
    AND r.SOURCE_CHANNEL = 'MIGRACIO'
    AND (CAST(rr.UUID_FACTURA_RECTIFICATIVA AS BINARY) <> CAST(r.UUID_FACTURA AS BINARY)
      OR CAST(COALESCE(r.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
      OR CAST(COALESCE(r.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
      OR CAST(rr.UUID_FACTURA_RECTIFICADA AS BINARY) <> CAST(original.UUID_FACTURA AS BINARY)
      OR CAST(COALESCE(r.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
      OR CAST(COALESCE(r.TIPUS_SERIE, '') AS BINARY) <> CAST('R' AS BINARY)
      OR CAST(COALESCE(r.TIPUS_FACTURA, '') AS BINARY) NOT IN
        (CAST('R1' AS BINARY), CAST('R2' AS BINARY), CAST('R3' AS BINARY),
         CAST('R4' AS BINARY), CAST('R5' AS BINARY))
      OR original.UUID_FACTURA IS NULL
      OR CAST(COALESCE(original.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
      OR CAST(COALESCE(original.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY)
      OR CAST(COALESCE(original.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
      OR CAST(COALESCE(original.TIPUS_SERIE, '') AS BINARY) NOT IN
        (CAST('A' AS BINARY), CAST('D' AS BINARY))
      OR CAST(COALESCE(rr.MODE_RECTIFICACIO, '') AS BINARY) NOT IN
        (CAST('DIFERENCIES' AS BINARY), CAST('SUBSTITUCIO' AS BINARY))
      OR TRIM(COALESCE(rr.MOTIU, '')) = ''
      OR NOT EXISTS (
        SELECT 1 FROM sif_dev.fact_rels AS fr
        WHERE fr.UUID_FACTURA = original.UUID_FACTURA
          AND CAST(fr.UUID_FACTURA AS BINARY) = CAST(original.UUID_FACTURA AS BINARY)
          AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
          AND fr.RELATION_TYPE = 'HISTORIC_LINK' AND fr.SOURCE_ID > 0))
)
UNION ALL
SELECT 'nonhistorical_target', COUNT(*)
FROM sif_dev.fact_rels AS fr
LEFT JOIN sif_dev.factura AS f ON f.UUID_FACTURA = fr.UUID_FACTURA
WHERE fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  AND (f.UUID_FACTURA IS NULL
    OR CAST(fr.UUID_FACTURA AS BINARY) <> CAST(f.UUID_FACTURA AS BINARY)
    OR CAST(COALESCE(f.ESTAT_FACTURA, '') AS BINARY) <> CAST('HISTORICAL' AS BINARY)
    OR CAST(COALESCE(f.SOURCE_CHANNEL, '') AS BINARY) <> CAST('MIGRACIO' AS BINARY)
    OR CAST(COALESCE(f.ESTAT_AEAT, '') AS BINARY) <> CAST('NO_VERIFACTU' AS BINARY))
UNION ALL
SELECT 'historic_invoice_missing_legacy_origin', COUNT(*)
FROM sif_dev.factura AS f
WHERE f.ESTAT_FACTURA = 'HISTORICAL'
  AND f.SOURCE_CHANNEL = 'MIGRACIO'
  AND NOT EXISTS (
    SELECT 1 FROM sif_dev.fact_rels AS fr
    WHERE fr.UUID_FACTURA = f.UUID_FACTURA
      AND fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
      AND fr.SOURCE_ID > 0 AND fr.RELATION_TYPE = 'HISTORIC_LINK')
UNION ALL
SELECT 'duplicate_relation_rows', COUNT(*)
FROM (
  SELECT SOURCE_ID, UUID_FACTURA FROM sif_dev.fact_rels
  WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  GROUP BY SOURCE_ID, UUID_FACTURA HAVING COUNT(*) > 1
) AS grouped
UNION ALL
SELECT 'origin_multiple_invoices', COUNT(*)
FROM (
  SELECT SOURCE_ID FROM sif_dev.fact_rels
  WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  GROUP BY SOURCE_ID HAVING COUNT(DISTINCT UUID_FACTURA) > 1
) AS grouped
UNION ALL
SELECT 'invoice_multiple_origins', COUNT(*)
FROM (
  SELECT UUID_FACTURA FROM sif_dev.fact_rels
  WHERE SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  GROUP BY UUID_FACTURA HAVING COUNT(DISTINCT SOURCE_ID) > 1
) AS grouped
UNION ALL
SELECT 'idempotency_multiple_origins', COUNT(*)
FROM (
  SELECT f.IDEMPOTENCY_KEY FROM sif_dev.fact_rels AS fr
  JOIN sif_dev.factura AS f ON f.UUID_FACTURA = fr.UUID_FACTURA
  WHERE fr.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
  GROUP BY f.IDEMPOTENCY_KEY
  HAVING COUNT(DISTINCT fr.SOURCE_ID) > 1
) AS grouped;

-- [5] SIF R evidence summary only (not a tax review):
SELECT
  COUNT(*) AS historical_r_in_sif,
  SUM(CASE WHEN EXISTS (
    SELECT 1 FROM sif_dev.factura_rectificacio rr
    WHERE rr.UUID_FACTURA_RECTIFICATIVA = r.UUID_FACTURA
  ) THEN 1 ELSE 0 END) AS historical_r_with_at_least_one_original_link
FROM sif_dev.factura r
WHERE r.ESTAT_FACTURA = 'HISTORICAL'
  AND r.SOURCE_CHANNEL = 'MIGRACIO'
  AND r.TIPUS_SERIE = 'R';

-- Interpretation:
--  * GATE 0 confirmed exactly 63,977 technical origins and zero anomalies in
--    its five aggregate controls. Do not infer the remaining 8 groups are zero.
--  * Table missing + no ledger row + 13/13 zero = preflight candidate only.
--  * Table missing + ledger row = STOP, investigate ledger/physical mismatch.
--  * Any failed SELECT, missing column, missing index, hidden trigger, stale
--    snapshot, or >0 blocking group = STOP and review. No direct DDL/DML.
--  * Prefix 8 is contiguous and also includes UC-010 / other migrations.
--    It must be planned and qualified by the canonical MigrationRunner on a
--    disposable MySQL 8 lab before an explicitly approved DEV application.
