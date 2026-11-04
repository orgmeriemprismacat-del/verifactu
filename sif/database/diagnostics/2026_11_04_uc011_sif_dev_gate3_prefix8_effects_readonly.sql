-- UC-011 / GATE 3 / 2026-11-04 / READ-ONLY
-- Physical and data compatibility review of the SEVEN PREDECESSORS of UC-011
-- within the canonical eight-file SIF prefix. This is NOT an apply plan.
-- Use the explicitly qualified sif_dev schema throughout: phpMyAdmin may
-- change the active DATABASE() to information_schema between statements.
-- Do not interpret a silent failure/empty query as zero. No DDL/DML is here.
-- If [1] lists a missing prerequisite, DO NOT execute [4]: it may fail.
-- NEVER run the eight migration SQL files directly in phpMyAdmin.

-- [1] Original columns referenced by migrations 1-7: should return NO ROWS.
WITH expected AS (
  SELECT 'usoc_lifecycle_execution' AS tbl, 'OPERATION' AS col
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
SELECT e.tbl AS taula, e.col AS columna, 'PREDECESSOR_INPUT_COLUMN_MISSING_STOP' AS estat
FROM expected AS e
LEFT JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA='sif_dev'
  AND CAST(c.TABLE_NAME AS BINARY)=CAST(e.tbl AS BINARY)
  AND CAST(c.COLUMN_NAME AS BINARY)=CAST(e.col AS BINARY)
WHERE c.COLUMN_NAME IS NULL
ORDER BY e.tbl,e.col;

-- [2] Additive GENERATED/ALTER columns that the seven migrations will create:
-- If any exists despite zero ledger rows, treat as PARTIAL/REVIEW, not GO.
WITH expected AS (
  SELECT 2 AS seq, 'sif_version' AS tbl, 'ACTIVE_UNIQUE_GUARD' AS col
  UNION ALL SELECT 4,'usoc_validation_decision','ACTIVE_ID_INSC'
  UNION ALL SELECT 5,'aeat_submission_attempt','RELEASE_ID'
  UNION ALL SELECT 7,'usoc_lifecycle_execution','ACTIVE_COURSE_CHANGE_KEY'
)
SELECT e.seq, e.tbl AS taula, e.col AS columna,
  CASE WHEN c.COLUMN_NAME IS NULL THEN 'NOT_PRESENT_AS_PENDING_EXPECTED'
    ELSE 'ALREADY_PRESENT_WITH_LEDGER_PENDING_REQUIRES_RECOVERY_REVIEW' END AS estat,
  c.COLUMN_TYPE AS tipus_actual, c.EXTRA AS extra_actual
FROM expected AS e
LEFT JOIN information_schema.COLUMNS AS c
  ON c.TABLE_SCHEMA='sif_dev'
 AND CAST(c.TABLE_NAME AS BINARY)=CAST(e.tbl AS BINARY)
 AND CAST(c.COLUMN_NAME AS BINARY)=CAST(e.col AS BINARY)
ORDER BY e.seq;

-- [3] Constraints, unique indexes and triggers that the seven migrations
-- create or replace. Presence does not prove exact physical compatibility.
SELECT 'CHECK' AS classe, TABLE_NAME AS taula, CONSTRAINT_NAME AS objecte,
  CASE WHEN CONSTRAINT_NAME='chk_usoc_lifecycle_operation'
       THEN 'EXPECTED_BEFORE_PREFIX_BUT_COMPARE_EXACT_DEFINITION'
       ELSE 'ALREADY_PRESENT_REVIEW_WITH_LEDGER_PENDING' END AS estat
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='sif_dev'
  AND CONSTRAINT_NAME IN (
    'chk_usoc_lifecycle_operation',
    'chk_sif_version_status_uc010',
    'chk_sif_version_activation_status_uc010',
    'chk_sif_version_state_singleton_uc010'
  )
UNION ALL
SELECT 'INDEX' AS classe, TABLE_NAME AS taula, INDEX_NAME AS objecte,
       'ALREADY_PRESENT_REVIEW_WITH_LEDGER_PENDING' AS estat
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='sif_dev'
  AND INDEX_NAME IN (
    'uq_sif_version_single_active',
    'uq_usoc_validation_active_inscription',
    'idx_aeat_attempt_release',
    'uq_usoc_lifecycle_active_course_change'
  )
GROUP BY TABLE_NAME, INDEX_NAME
UNION ALL
SELECT 'TRIGGER' AS classe, EVENT_OBJECT_TABLE AS taula,
       TRIGGER_NAME AS objecte, 'REVIEW_BODY_AND_DEFINER_BEFORE_REPLACEMENT' AS estat
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA='sif_dev'
  AND TRIGGER_NAME IN (
    'trg_sif_version_activation_no_update',
    'trg_sif_version_activation_no_delete',
    'trg_sif_version_state_no_delete'
  )
ORDER BY classe,taula,objecte;

-- [4] READ-ONLY data compatibility checks for migrations 1-7.
-- IMPORTANT: run only after [1] returns no missing columns.
-- Zero results support a candidate, not authorization: the canonical
-- runner must inspect all physical effects, trigger privileges and ledger.
SELECT 'usoc_operation_not_allowed_after_check' AS control, COUNT(*) AS incidencies
FROM sif_dev.usoc_lifecycle_execution
WHERE OPERATION IS NULL OR OPERATION NOT IN ('CANCELLATION','COURSE_CHANGE')
UNION ALL
SELECT 'uc010_sif_version_invalid_status',COUNT(*)
FROM sif_dev.sif_version
WHERE STATUS IS NULL OR STATUS NOT IN ('DRAFT','ACTIVE','SUPERSEDED')
UNION ALL
SELECT 'uc010_multiple_ACTIVE_versions', GREATEST(COUNT(*)-1,0)
FROM sif_dev.sif_version
WHERE STATUS='ACTIVE'
UNION ALL
SELECT 'uc010_activation_invalid_status',COUNT(*)
FROM sif_dev.sif_version_activation
WHERE STATUS IS NULL OR STATUS<>'ACTIVATED'
UNION ALL
SELECT 'uc010_singleton_id_not_one',COUNT(*)
FROM sif_dev.sif_version_state
WHERE ID IS NULL OR ID<>1
UNION ALL
SELECT 'usoc_requested_duplicate_inscription',COUNT(*)
FROM (
  SELECT ID_INSC FROM sif_dev.usoc_validation_decision
  WHERE STATE='REQUESTED' AND ID_INSC IS NOT NULL
  GROUP BY ID_INSC HAVING COUNT(*)>1
) AS dup
UNION ALL
SELECT 'usoc_course_change_active_duplicate_key',COUNT(*)
FROM (
  SELECT CONCAT(ID_INSC, ':', IDPAG) AS active_key
  FROM sif_dev.usoc_lifecycle_execution
  WHERE OPERATION='COURSE_CHANGE'
    AND STATE IN ('REQUESTED','REVIEW_REQUIRED')
    AND ID_INSC IS NOT NULL AND IDPAG IS NOT NULL
  GROUP BY CONCAT(ID_INSC, ':', IDPAG)
  HAVING COUNT(*)>1
) AS dup
UNION ALL
SELECT 'uc010_singleton_null_pointer_with_active_version',COUNT(*)
FROM sif_dev.sif_version_state AS s
WHERE s.ID=1 AND s.ACTIVE_UUID_VERSION IS NULL
  AND (SELECT COUNT(*) FROM sif_dev.sif_version WHERE STATUS='ACTIVE')=1;

-- [5] Full event count and source table motor metadata (no row details).
SELECT t.TABLE_NAME AS taula, t.TABLE_TYPE AS tipus, t.ENGINE AS motor
FROM information_schema.TABLES AS t
WHERE t.TABLE_SCHEMA='sif_dev'
  AND t.TABLE_NAME IN (
    'usoc_lifecycle_execution','usoc_validation_decision',
    'sif_version','sif_version_activation','sif_version_state',
    'aeat_submission_attempt'
  )
ORDER BY t.TABLE_NAME;

-- Interpretation:
-- 1: no rows; 2: four rows, normally 'NOT_PRESENT_AS_PENDING_EXPECTED';
-- 3: expected predecessor baseline CHECK may be present; any OTHER objects
--    present with missing ledger rows require partial-migration assessment;
-- 4: all values zero (the last can be 1 in the known one-ACTIVE state:
--    the original UC010 UPDATE is conditional, so review it; never alter it
--    manually); 5: six BASE TABLE / InnoDB as seen in GATE 2.
-- This does NOT waive a full MySQL8 disposable lab replay or CLI-only
-- MigrationRunner::migrateStructurePrefix with explicit independent GO.
