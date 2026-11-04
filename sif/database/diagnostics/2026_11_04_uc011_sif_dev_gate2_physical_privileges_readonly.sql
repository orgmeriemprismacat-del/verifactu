-- UC-011 / GATE 2 (revised) / 2026-11-04 / READ ONLY / sif_dev / MySQL 8.0.40.
-- GATE 0 and 1 have been reported by the operator as clean, but the
-- canonical MigrationRunner has NOT been run or authorized.
--
-- Execute only the SELECTs below from phpMyAdmin.
-- IMPORTANT: phpMyAdmin may silently switch DATABASE() to information_schema.
-- All metadata predicates below pin the exact target 'sif_dev' and DO NOT
-- depend on DATABASE(). The previous version incorrectly classified table
-- inventory and trigger grants when the active schema changed. Ignore
-- previous GATE 2 results for those two sections and re-run this revision.
-- A selected schema other than sif_dev does NOT make this script mutate it.
-- This checks physical source shape, unique indexes, possible constraint
-- collisions, and the visibility of DIRECT schema-wide TRIGGER grants.
-- The grant result is valid ONLY for CURRENT_USER() of THIS session;
-- if the canonical runner connects with a different account, it MUST check
-- its own privileges independently. No username or secret is printed.
--
-- No result here authorizes DDL, fiscal imports, AEAT or production.
-- A failed SELECT is UNKNOWN/STOP, never PASS.

-- [1] Show ONLY missing or divergent source columns expected by the exact
-- HistoricalInvoiceIdentityMigrationRecoveryGuard::sourceColumns().
WITH required AS (
  SELECT 'factura' AS table_name,'UUID_FACTURA' AS column_name,
    'char(36)' AS expected_type,'NO' AS expected_nullable,'utf8mb4' AS expected_charset,
    'utf8mb4_unicode_ci' AS expected_collation
  UNION ALL SELECT 'factura','IDEMPOTENCY_KEY','varchar(100)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'factura','ESTAT_FACTURA','varchar(20)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'factura','SOURCE_CHANNEL','varchar(30)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'fact_rels','UUID_FACTURA','char(36)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'fact_rels','SOURCE_TYPE','varchar(30)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'fact_rels','SOURCE_ID','bigint','YES',NULL,NULL
  UNION ALL SELECT 'fact_rels','RELATION_TYPE','varchar(30)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'factura_linia','UUID_FACTURA','char(36)','NO','utf8mb4','utf8mb4_unicode_ci'
  UNION ALL SELECT 'factura_linia','SOURCE_TYPE','varchar(30)','YES','utf8mb4','utf8mb4_unicode_ci'
)
SELECT r.table_name AS taula, r.column_name AS columna,
       'MISSING_OR_DIFFERENT_SOURCE_DEFINITION' AS resultat,
       c.COLUMN_TYPE AS tipus_actual, c.IS_NULLABLE AS null_actual,
       c.CHARACTER_SET_NAME AS charset_actual, c.COLLATION_NAME AS collation_actual,
       c.EXTRA AS extra_actual
FROM required r
LEFT JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA='sif_dev'
 AND CAST(c.TABLE_NAME AS BINARY)=CAST(r.table_name AS BINARY)
 AND CAST(c.COLUMN_NAME AS BINARY)=CAST(r.column_name AS BINARY)
WHERE c.COLUMN_NAME IS NULL
   OR NOT (c.COLUMN_TYPE <=> r.expected_type)
   OR NOT (c.IS_NULLABLE <=> r.expected_nullable)
   OR NOT (c.EXTRA <=> '')
   OR NOT (c.GENERATION_EXPRESSION <=> '')
   OR NOT (c.CHARACTER_SET_NAME <=> r.expected_charset)
   OR NOT (c.COLLATION_NAME <=> r.expected_collation)
ORDER BY r.table_name, r.column_name;

-- [2] Both factura columns must have a visible, unprefixed, single-column
-- UNIQUE/PRIMARY BTREE index; arbitrary composite uniqueness is insufficient.
WITH required AS (
 SELECT 'UUID_FACTURA' AS column_name
 UNION ALL SELECT 'IDEMPOTENCY_KEY'
)
SELECT r.column_name AS columna,
 CASE WHEN EXISTS (
   SELECT 1 FROM information_schema.STATISTICS s
   WHERE s.TABLE_SCHEMA='sif_dev' AND s.TABLE_NAME='factura'
     AND s.NON_UNIQUE=0
   GROUP BY s.INDEX_NAME
   HAVING COUNT(*)=1
      AND MAX(s.COLUMN_NAME)=r.column_name
      AND MAX(s.SEQ_IN_INDEX)=1
      AND SUM(s.SUB_PART IS NOT NULL)=0
      AND SUM(s.COLLATION <> 'A' OR s.COLLATION IS NULL)=0
      AND SUM(s.INDEX_TYPE <> 'BTREE' OR s.INDEX_TYPE IS NULL)=0
      AND SUM(s.IS_VISIBLE <> 'YES' OR s.IS_VISIBLE IS NULL)=0
      AND SUM(s.EXPRESSION IS NOT NULL)=0
 ) THEN 'QUALIFIED_SINGLE_COLUMN_UNIQUE_KEY'
 ELSE 'MISSING_OR_UNQUALIFIED_UNIQUE_KEY_STOP'
 END AS estat
FROM required r;

-- [3] The canonical target table is absent in GATE 0; constraint names
-- must not be preoccupied by other tables in the same schema.
SELECT CONSTRAINT_NAME AS nom_colisio, TABLE_NAME AS taula_conflicte,
       'CONSTRAINT_NAME_COLLISION_STOP' AS estat
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA='sif_dev'
  AND CONSTRAINT_NAME IN (
    'chk_historical_invoice_legacy_source_type',
    'chk_historical_invoice_legacy_source_id',
    'fk_historical_invoice_legacy_factura'
  )
ORDER BY CONSTRAINT_NAME, TABLE_NAME;

-- [4] Direct TRIGGER grant check for THIS authenticated DB account only.
-- The active phpMyAdmin schema might be information_schema, but the grants
-- queried are explicitly for sif_dev. The currently authenticated account
-- can be DIFFERENT from the SIF CLI runner account, which must be checked
-- from its own connection before any future execution.
-- A direct whole-schema grant is required by the current recovery guard,
-- regardless of whether any trigger currently exists on the source tables.
-- PhpMyAdmin privilege != application's ConnectionFactory privilege unless
-- both authenticated accounts are identical. No account name is exported.
SELECT
  'sif_dev' AS esquema_comprovat,
  DATABASE() AS esquema_actiu_phpmyadmin,
  @@partial_revokes AS partial_revokes,
  (
    SELECT COUNT(*) FROM information_schema.SCHEMA_PRIVILEGES sp
    WHERE sp.TABLE_SCHEMA='sif_dev' AND sp.PRIVILEGE_TYPE='TRIGGER'
      AND CAST(REPLACE(sp.GRANTEE, CHAR(39), '') AS BINARY)=CAST(CURRENT_USER() AS BINARY)
  ) AS grants_schema_trigger_directes,
  (
    SELECT COUNT(*) FROM information_schema.USER_PRIVILEGES up
    WHERE up.PRIVILEGE_TYPE='TRIGGER'
      AND CAST(REPLACE(up.GRANTEE, CHAR(39), '') AS BINARY)=CAST(CURRENT_USER() AS BINARY)
  ) AS grants_globals_trigger_directes,
  CASE WHEN EXISTS (
    SELECT 1 FROM information_schema.SCHEMA_PRIVILEGES sp
    WHERE sp.TABLE_SCHEMA='sif_dev' AND sp.PRIVILEGE_TYPE='TRIGGER'
      AND CAST(REPLACE(sp.GRANTEE, CHAR(39), '') AS BINARY)=CAST(CURRENT_USER() AS BINARY)
  ) OR (
    @@partial_revokes=0 AND EXISTS (
      SELECT 1 FROM information_schema.USER_PRIVILEGES up
      WHERE up.PRIVILEGE_TYPE='TRIGGER'
        AND CAST(REPLACE(up.GRANTEE, CHAR(39), '') AS BINARY)=CAST(CURRENT_USER() AS BINARY)
    )
  ) THEN 'DIRECT_WHOLE_SCHEMA_TRIGGER_GRANT_VISIBLE_FOR_THIS_ACCOUNT'
    ELSE 'TRIGGER_GRANT_NOT_QUALIFIED_FOR_THIS_ACCOUNT' END AS estat;

-- [5] Inventory only: the previous seven prefix files touch USOC, UC-010,
-- Scope is explicitly sif_dev regardless of phpMyAdmin context. 'ABSENT'
-- now refers to a real missing object in sif_dev (subject to metadata
-- visibility for the current DB account), not to information_schema.
-- AEAT, and debt claims. Table presence alone does not prove any migration
-- has run; the canonical runner must qualify every physical effect.
WITH required AS (
 SELECT 'usoc_lifecycle_execution' AS table_name
 UNION ALL SELECT 'sif_version'
 UNION ALL SELECT 'sif_version_state'
 UNION ALL SELECT 'sif_version_activation'
 UNION ALL SELECT 'usoc_validation_decision'
 UNION ALL SELECT 'aeat_submission_attempt'
 UNION ALL SELECT 'debt_claim_case'
 UNION ALL SELECT 'debt_claim_event'
)
SELECT r.table_name AS taula, COALESCE(t.TABLE_TYPE,'ABSENT') AS tipus,
       COALESCE(t.ENGINE,'ABSENT') AS motor,
       CASE WHEN t.TABLE_NAME IS NULL THEN 'REQUIRES_CANONICAL_PREFIX_REVIEW'
            ELSE 'PRESENT_NEEDS_EXACT_PHYSICAL_COMPARISON' END AS estat
FROM required r LEFT JOIN information_schema.TABLES t
  ON t.TABLE_SCHEMA='sif_dev'
 AND CAST(t.TABLE_NAME AS BINARY)=CAST(r.table_name AS BINARY)
ORDER BY r.table_name;

-- GATE 2 expected interpretation:
-- [1] No rows, [2] two QUALIFIED, [3] no rows, [4] direct grant visible
-- for the actual future runner account, [5] inventory to be checked by runner.
-- A green result is NOT MySQL-lab replay proof or authority to apply prefix 8.
