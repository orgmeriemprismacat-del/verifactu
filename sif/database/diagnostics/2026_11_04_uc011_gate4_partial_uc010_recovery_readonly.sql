-- UC-011 / GATE 4 / 04-11-2026 / READ-ONLY / MySQL 8.0.40.
-- Purpose: qualify the PRE-EXISTING partial UC-010 effects found at GATE 3,
-- before the canonical eight-file SIF migration prefix is planned/applied.
-- Scope is fixed to sif_dev, because phpMyAdmin can switch DATABASE() to
-- information_schema. No row-level identities, UUIDs, NIFs or user details.
-- NO CREATE / ALTER / INSERT / UPDATE / DELETE / GRANT / manual ledger writes.
-- Any SQL error = STOP. No result here authorizes applying the prefix.

-- [1] The canonical Uc010MigrationSafetyGuard::firstBlockRecoveryGovernance()
-- requires no rows in version, activation and USOC execution history, plus
-- exactly one untouched singleton state row (ID=1, null pointer, lock=0).
-- A zero in GATE3's data-validity checks DID NOT establish these conditions.
SELECT
  (SELECT COUNT(*) FROM sif_dev.sif_version) AS versions_existents,
  (SELECT COUNT(*) FROM sif_dev.sif_version_activation) AS activacions_existents,
  (SELECT COUNT(*) FROM sif_dev.usoc_lifecycle_execution) AS execucions_usoc_existents,
  (SELECT COUNT(*) FROM sif_dev.sif_version_state) AS files_estat_version,
  (SELECT COUNT(*) FROM sif_dev.sif_version_state
   WHERE ID=1 AND ACTIVE_UUID_VERSION IS NULL AND LOCK_VERSION=0) AS singleton_original_qualificat,
  CASE
    WHEN (SELECT COUNT(*) FROM sif_dev.sif_version)=0
     AND (SELECT COUNT(*) FROM sif_dev.sif_version_activation)=0
     AND (SELECT COUNT(*) FROM sif_dev.usoc_lifecycle_execution)=0
     AND (SELECT COUNT(*) FROM sif_dev.sif_version_state)=1
     AND (SELECT COUNT(*) FROM sif_dev.sif_version_state
          WHERE ID=1 AND ACTIVE_UUID_VERSION IS NULL AND LOCK_VERSION=0)=1
    THEN 'CANDIDATE_FOR_EXACT_CANONICAL_RECOVERY_GUARD'
    ELSE 'CANONICAL_FIRST_BLOCK_GOVERNANCE_BLOCKED_REVIEW' END AS estat;

-- [2] Generated ACTIVE guard. Must be inspected against the canonical native
-- definition; existence is not proof of equivalence.
SELECT
  COLUMN_NAME AS columna, COLUMN_TYPE AS tipus, IS_NULLABLE AS admet_null,
  COLUMN_DEFAULT AS valor_per_defecte, EXTRA AS extra,
  GENERATION_EXPRESSION AS expressio_generada,
  CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation,
  COLUMN_COMMENT AS comentari
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME='sif_version'
  AND COLUMN_NAME='ACTIVE_UNIQUE_GUARD';

-- [3] Native CHECK definitions and whether they are enforced. A constraint
-- name alone is insufficient. The expected UC-010 checks must be compared
-- exactly by the canonical PHP safety guard, not manually edited.
SELECT t.TABLE_NAME AS taula, t.CONSTRAINT_NAME AS nom,
       t.CONSTRAINT_TYPE AS tipus, t.ENFORCED AS enforced,
       c.CHECK_CLAUSE AS definicio
FROM information_schema.TABLE_CONSTRAINTS t
LEFT JOIN information_schema.CHECK_CONSTRAINTS c
  ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA
 AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
WHERE t.TABLE_SCHEMA='sif_dev' AND t.CONSTRAINT_NAME IN (
  'chk_sif_version_status_uc010',
  'chk_sif_version_activation_status_uc010',
  'chk_sif_version_state_singleton_uc010',
  'chk_usoc_lifecycle_operation'
)
ORDER BY t.TABLE_NAME, t.CONSTRAINT_NAME;

-- [4] Exact metadata for the UNIQUE index on the generated ACTIVE column.
-- An index with the right name but different columns is not acceptable.
SELECT INDEX_NAME AS index_name, NON_UNIQUE AS non_unique,
       SEQ_IN_INDEX AS posicio, COLUMN_NAME AS columna,
       SUB_PART AS prefix_length, COLLATION AS ordre,
       INDEX_TYPE AS tipus, IS_VISIBLE AS visible,
       EXPRESSION AS expressio, INDEX_COMMENT AS comentari,
       PACKED AS packed
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME='sif_version'
  AND INDEX_NAME='uq_sif_version_single_active'
ORDER BY SEQ_IN_INDEX;

-- [5] Existing trigger names and count for the governance tables.
-- Do not publish DEFINER, SQL_MODE or the bodies of any private triggers.
-- The canonical runner independently validates those native attributes.
SELECT EVENT_OBJECT_TABLE AS taula, TRIGGER_NAME AS nom,
       ACTION_TIMING AS moment, EVENT_MANIPULATION AS operacio,
       ACTION_ORDER AS ordre
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA='sif_dev'
  AND EVENT_OBJECT_TABLE IN (
    'sif_version', 'sif_version_activation', 'sif_version_state',
    'usoc_lifecycle_execution'
  )
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;

-- Results: [1] is the immediate decision point. Even a good value is only
-- a candidate. [2]-[5] must be compared to the exact guard and the selected
-- original prefix; a partially completed first migration may be recovered
-- ONLY via MigrationRunner with plan/ledger/source hashes and postflight.
-- NEVER manually update sif_schema_migration or run the old ALTER again.
