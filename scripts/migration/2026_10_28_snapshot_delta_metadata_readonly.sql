-- Snapshot-delta preflight · SELECT-only / phpMyAdmin / MySQL 8.
-- Execute THREE TIMES selecting, respectively:
--   1. web_snapshot_20261013_<reviewed> (private restored source dump)
--   2. web_dev (or disposable web_test_rebuild_<id>)
--   3. gestio_dev (or disposable gestio_test_rebuild_<id>)
-- Export four CSVs per schema plus one FK CSV: 15 total (all private).
-- Every export carries TABLE_SCHEMA so the offline compiler refuses accidental
-- mixups of source/destination metadata, including exports from production.
-- Never export raw data to Git, and never use the live production source
-- in this operation. The source dump SHA256 must be independently verified.
-- Inspect each result's DATABASE(), engine, trigger, FK and timestamp.
SELECT DATABASE() AS schema_selected, VERSION() AS mysql_version,
       @@SESSION.foreign_key_checks AS fk_checks,
       @@SESSION.sql_mode AS sql_mode;
SELECT TABLE_SCHEMA,TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME;
-- Export ONLY this result as *_columns.csv (comma-delimited UTF-8):
SELECT TABLE_SCHEMA,TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,
       EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,DATA_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
ORDER BY TABLE_NAME,ORDINAL_POSITION;
-- Export ONLY this result as *_indexes.csv (comma-delimited UTF-8):
SELECT TABLE_SCHEMA,TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
-- The generator refuses missing/changed primary keys; these checks
-- additionally reveal triggers/constraints that may cause side effects.
SELECT TRIGGER_SCHEMA AS TABLE_SCHEMA,TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_STATEMENT
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA=DATABASE()
ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME;
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA=DATABASE()
ORDER BY TABLE_NAME,CONSTRAINT_NAME;
-- Export ONLY this result as *_fks.csv. Empty results MUST be saved
-- with the exact CSV header: they are evidence of no FK constraints.
SELECT TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_SCHEMA,
       REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,ORDINAL_POSITION
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;
-- If the source is not a restored and stable snapshot, or if any DDL
-- is not yet approved on the target, STOP. No INSERTs in this script.
