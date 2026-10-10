-- UC-071 / INTRA DEV: safe physical schema state report.
-- READ ONLY: SELECT from information_schema; no data rows, ALTER, DROP or CREATE.
-- The result is a candidate classification, NEVER permission to auto-run a migration.
-- Run in phpMyAdmin on the INTRA DEV MySQL host; capture outputs for the audit.
USE `intra_dev`;

WITH
tables_state AS (
    SELECT COUNT(*) AS total_tables,
           COALESCE(SUM(TABLE_NAME = 'motiu_canvi'),0) AS motiu_exists,
           COALESCE(SUM(TABLE_NAME = 'model_calendaris'),0) AS unused_model_calendaris_exists,
           COALESCE(SUM(TABLE_NAME = 'intra_apartat_permission'),0) AS apartat_permission_exists,
           COALESCE(SUM(ENGINE <> 'InnoDB'),0) AS non_innodb,
           COALESCE(SUM(TABLE_COLLATION NOT LIKE 'utf8mb4_%'),0) AS non_utf8mb4
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = 'intra_dev' AND TABLE_TYPE = 'BASE TABLE'
),
columns_state AS (
    SELECT COUNT(*) AS trace_columns
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = 'intra_dev'
      AND TABLE_NAME = 'motiu_canvi'
      AND COLUMN_NAME IN
          ('SIF_UUID_EVENT','ID_INSC_DESTI','ACTOR_ID','CORRELATION_ID',
           'REASON_CODE','OCCURRED_AT')
),
indexes_state AS (
    SELECT COUNT(DISTINCT CASE
             WHEN TABLE_NAME = 'motiu_canvi'
               AND INDEX_NAME IN ('uq_motiu_canvi_sif_event',
                                  'idx_motiu_canvi_insc_occurred')
             THEN INDEX_NAME END) AS trace_indexes,
           COUNT(DISTINCT CASE
             WHEN INDEX_NAME IN
                ('idx_intra_apartats_menu','idx_intra_apartats_url',
                 'idx_intra_params_key_window','idx_intra_params_type_window',
                 'idx_intra_ent_resp_window','idx_intra_entitats_rao',
                 'idx_intra_pendents_oberts','idx_intra_pendents_fets',
                 'idx_intra_pendents_usuari','idx_intra_xarxes_data')
             THEN CONCAT(TABLE_NAME, ':', INDEX_NAME) END) AS query_indexes
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = 'intra_dev'
),
fk_state AS (
    SELECT COUNT(*) AS application_fks
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = 'intra_dev'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
      AND TABLE_NAME IN
          ('intra_user_role','intra_role_permission',
           'intra_sif_action_journal','intra_apartat_permission')
)
SELECT
    DATABASE() AS selected_database,
    @@version AS mysql_version,
    t.total_tables, t.motiu_exists, t.unused_model_calendaris_exists,
    t.apartat_permission_exists, t.non_innodb, t.non_utf8mb4,
    c.trace_columns, i.trace_indexes, i.query_indexes, f.application_fks,
    CASE
      WHEN t.motiu_exists <> 1 OR t.non_innodb <> 0 OR t.non_utf8mb4 <> 0
        THEN 'STOP_INCOMPATIBLE_SCHEMA'
      WHEN t.total_tables = 15
       AND t.unused_model_calendaris_exists = 0
       AND t.apartat_permission_exists = 1
       AND c.trace_columns = 6 AND i.trace_indexes = 2
       AND i.query_indexes = 10 AND f.application_fks = 7
        THEN 'CANDIDATE_GREENFIELD_RUN_NAMED_POSTFLIGHT'
      WHEN t.total_tables = 15
       AND t.unused_model_calendaris_exists = 1
       AND t.apartat_permission_exists = 0
       AND c.trace_columns = 0 AND i.trace_indexes = 0
       AND i.query_indexes = 0
        THEN 'CANDIDATE_000001_AFTER_FULL_PREFLIGHT'
      WHEN t.total_tables = 16
       AND t.unused_model_calendaris_exists = 1
       AND t.apartat_permission_exists = 1
       AND c.trace_columns = 0 AND i.trace_indexes = 0
       AND i.query_indexes = 10 AND f.application_fks = 7
        THEN 'CANDIDATE_000002_AFTER_FULL_PREFLIGHT'
      WHEN t.total_tables = 16
       AND t.unused_model_calendaris_exists = 1
       AND t.apartat_permission_exists = 1
       AND c.trace_columns = 6 AND i.trace_indexes = 2
       AND i.query_indexes = 10 AND f.application_fks = 7
        THEN 'CANDIDATE_WITH_UNUSED_LEGACY_TABLE_NO_DROP'
      ELSE 'STOP_PARTIAL_OR_UNRECOGNIZED_SCHEMA'
    END AS diagnostic_state
FROM tables_state t
CROSS JOIN columns_state c
CROSS JOIN indexes_state i
CROSS JOIN fk_state f;

-- Further schema-only evidence; zero result rows can be legitimate.
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,
       CHARACTER_SET_NAME, COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columns_in_order
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='intra_dev' AND TABLE_NAME='motiu_canvi'
GROUP BY INDEX_NAME, NON_UNIQUE
ORDER BY INDEX_NAME;

-- Candidate classification only. Also run the existing preflight and
-- the full named-table postflight; no production MySQL was contacted.
