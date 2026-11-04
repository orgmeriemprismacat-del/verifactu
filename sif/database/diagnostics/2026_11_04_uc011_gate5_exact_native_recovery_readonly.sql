-- UC-011 / GATE 5 / 2026-11-04 / SELECT ONLY / sif_dev
-- The GATE 4 output truncates the canonical UC010 expressions. These five
-- SELECTs compare the exact native MySQL 8.0.40 bytes, not displayed excerpts.
-- Also check the initial 58-row ledger count and omitted prerequisite columns.
-- All schema names are explicit; phpMyAdmin may use information_schema.
-- NO GRANT, DDL, DML, original invoice import or ledger change. A failure
-- means stop and review, not infer a missing result is zero.

-- [1] Aggregate ledger position. Runner must independently verify ALL SHA.
SELECT COUNT(*) AS ledger_filas,
       COALESCE(SUM(SHA256 NOT REGEXP '^[0-9A-Fa-f]{64}$'),0) AS hashes_format_invalid,
       COALESCE(SUM(MIGRATION_FILE IN (
          '2026_10_02_000033_allow_usoc_course_change_execution.sql',
          '2026_10_04_000001_harden_uc010_version_governance.sql',
          '2026_10_04_000002_harden_uc010_singleton_state.sql',
          '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql',
          '2026_10_08_000001_add_aeat_attempt_release_id.sql',
          '2026_10_08_000001_add_debt_claim_case.sql',
          '2026_10_08_000001_guard_active_usoc_course_change.sql',
          '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'
       )),0) AS prefix8_registrat
FROM sif_dev.sif_schema_migration;

-- [2] Exact first-block governance source metadata. Zero rows expected.
WITH required AS (
  SELECT 'usoc_lifecycle_execution' AS tbl,'OPERATION' AS col,
    'varchar(30)' AS typ,'NO' AS nullable,NULL AS defval,
    'utf8mb4' AS charset,'utf8mb4_unicode_ci' AS coll
  UNION ALL SELECT 'sif_version','UUID_VERSION','char(36)','NO',NULL,'utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'sif_version','STATUS','varchar(30)','NO','DRAFT','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'sif_version_activation','STATUS','varchar(30)','NO','ACTIVATED','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'sif_version_state','ID','tinyint','NO',NULL,NULL,NULL
  UNION ALL SELECT 'sif_version_state','ACTIVE_UUID_VERSION','char(36)','YES',NULL,'utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'sif_version_state','LOCK_VERSION','bigint','NO','0',NULL,NULL
)
SELECT e.tbl AS taula,e.col AS columna,'BASE_COLUMN_DEFINITION_MISMATCH_STOP' AS estat
FROM required e LEFT JOIN information_schema.COLUMNS c
 ON c.TABLE_SCHEMA='sif_dev'
 AND CAST(c.TABLE_NAME AS BINARY)=CAST(e.tbl AS BINARY)
 AND CAST(c.COLUMN_NAME AS BINARY)=CAST(e.col AS BINARY)
WHERE c.COLUMN_NAME IS NULL OR NOT (c.COLUMN_TYPE <=> e.typ)
 OR NOT (c.IS_NULLABLE <=> e.nullable)
 OR NOT (c.COLUMN_DEFAULT <=> e.defval)
 OR NOT (c.CHARACTER_SET_NAME <=> e.charset)
 OR NOT (c.COLLATION_NAME <=> e.coll)
 OR NOT (c.EXTRA <=> '') OR NOT (c.GENERATION_EXPRESSION <=> '')
ORDER BY e.tbl,e.col;

-- [3] Exact generated column expression accepted by the PHP recovery guard.
-- Construct native backticks with CHAR(96) and single quotes with CHAR(39).
-- The one additional alternative escapes quotes using CHAR(92).
WITH expected AS (
 SELECT CONCAT('(case when (',CHAR(96),'STATUS',CHAR(96),
   ' = _utf8mb4',CHAR(39),'ACTIVE',CHAR(39),') then 1 else NULL end)') AS expr
)
SELECT 'sif_version.ACTIVE_UNIQUE_GUARD' AS objecte,
 CASE
  WHEN c.COLUMN_NAME IS NULL THEN 'GENERATED_COLUMN_ABSENT_STOP'
  WHEN NOT (c.COLUMN_TYPE='tinyint' AND c.IS_NULLABLE='YES'
    AND c.COLUMN_DEFAULT IS NULL AND c.EXTRA='STORED GENERATED'
    AND c.CHARACTER_SET_NAME IS NULL AND c.COLLATION_NAME IS NULL
    AND c.COLUMN_COMMENT='') THEN 'GENERATED_COLUMN_METADATA_MISMATCH_STOP'
  WHEN CAST(c.GENERATION_EXPRESSION AS BINARY)=CAST(e.expr AS BINARY)
    OR CAST(c.GENERATION_EXPRESSION AS BINARY)=CAST(
      REPLACE(e.expr,CHAR(39),CONCAT(CHAR(92),CHAR(39))) AS BINARY)
    THEN 'EXACT_CANONICAL_GENERATED_EXPRESSION_MATCH'
  ELSE 'GENERATED_EXPRESSION_BYTES_DIFFER_STOP'
 END AS estat
FROM expected e LEFT JOIN information_schema.COLUMNS c
 ON c.TABLE_SCHEMA='sif_dev' AND c.TABLE_NAME='sif_version'
 AND c.COLUMN_NAME='ACTIVE_UNIQUE_GUARD';

-- [4] Four exact native CHECK expressions accepted by the PHP first-block
-- safety guard; USOC is expected to have the original CANCELLATION-only CHECK.
WITH expected AS (
 SELECT 'sif_version' AS tbl,'chk_sif_version_status_uc010' AS cname,
 CONCAT('(',CHAR(96),'STATUS',CHAR(96),' in (_utf8mb4',
   CHAR(39),'DRAFT',CHAR(39),',_utf8mb4',
   CHAR(39),'ACTIVE',CHAR(39),',_utf8mb4',
   CHAR(39),'SUPERSEDED',CHAR(39),'))') AS expr
 UNION ALL SELECT 'sif_version_activation','chk_sif_version_activation_status_uc010',
 CONCAT('(',CHAR(96),'STATUS',CHAR(96),' = _utf8mb4',CHAR(39),'ACTIVATED',CHAR(39),')')
 UNION ALL SELECT 'sif_version_state','chk_sif_version_state_singleton_uc010',
 CONCAT('(',CHAR(96),'ID',CHAR(96),' = 1)')
 UNION ALL SELECT 'usoc_lifecycle_execution','chk_usoc_lifecycle_operation',
 CONCAT('(',CHAR(96),'OPERATION',CHAR(96),' = _utf8mb4',CHAR(39),'CANCELLATION',CHAR(39),')')
)
SELECT e.tbl AS taula,e.cname AS nom,
 CASE
  WHEN t.CONSTRAINT_NAME IS NULL OR c.CONSTRAINT_NAME IS NULL
    THEN 'CHECK_ABSENT_STOP'
  WHEN t.CONSTRAINT_TYPE<>'CHECK' OR t.ENFORCED<>'YES'
    THEN 'CHECK_TYPE_OR_ENFORCEMENT_MISMATCH_STOP'
  WHEN CAST(c.CHECK_CLAUSE AS BINARY)=CAST(e.expr AS BINARY)
    OR CAST(c.CHECK_CLAUSE AS BINARY)=CAST(
       REPLACE(e.expr,CHAR(39),CONCAT(CHAR(92),CHAR(39))) AS BINARY)
    THEN 'EXACT_CANONICAL_CHECK_MATCH'
  ELSE 'CHECK_EXPRESSION_BYTES_DIFFER_STOP'
 END AS estat
FROM expected e
LEFT JOIN information_schema.TABLE_CONSTRAINTS t
 ON t.TABLE_SCHEMA='sif_dev'
 AND CAST(t.TABLE_NAME AS BINARY)=CAST(e.tbl AS BINARY)
 AND CAST(t.CONSTRAINT_NAME AS BINARY)=CAST(e.cname AS BINARY)
LEFT JOIN information_schema.CHECK_CONSTRAINTS c
 ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
ORDER BY e.tbl,e.cname;

-- [5] Missing prerequisite columns, which the operator did not provide
-- explicitly from GATE 3. No rows expected.
WITH required AS (
 SELECT 'usoc_lifecycle_execution' AS tbl,'OPERATION' AS col
 UNION ALL SELECT 'usoc_lifecycle_execution','STATE'
 UNION ALL SELECT 'usoc_lifecycle_execution','ID_INSC'
 UNION ALL SELECT 'usoc_lifecycle_execution','IDPAG'
 UNION ALL SELECT 'usoc_validation_decision','STATE'
 UNION ALL SELECT 'usoc_validation_decision','ID_INSC'
 UNION ALL SELECT 'sif_version','STATUS'
 UNION ALL SELECT 'sif_version','UUID_VERSION'
 UNION ALL SELECT 'sif_version_activation','STATUS'
 UNION ALL SELECT 'sif_version_state','ID'
 UNION ALL SELECT 'sif_version_state','ACTIVE_UUID_VERSION'
 UNION ALL SELECT 'aeat_submission_attempt','ENDPOINT_CODE'
 UNION ALL SELECT 'aeat_submission_attempt','ENVIRONMENT'
)
SELECT r.tbl AS taula,r.col AS columna,'MISSING_PREDECESSOR_COLUMN_STOP' AS estat
FROM required r LEFT JOIN information_schema.COLUMNS c
 ON c.TABLE_SCHEMA='sif_dev'
 AND CAST(c.TABLE_NAME AS BINARY)=CAST(r.tbl AS BINARY)
 AND CAST(c.COLUMN_NAME AS BINARY)=CAST(r.col AS BINARY)
WHERE c.COLUMN_NAME IS NULL
ORDER BY r.tbl,r.col;

-- Expected: [1] 58/0/0, [2] zero rows, [3] one EXACT match,
-- [4] four EXACT matches, [5] zero rows.
-- These conditions are NOT proof that a live CLI plan/replay/DDL is safe.
