-- UC-125 footer request / original confirmation schema inspection.
-- PREPARED / NOT EXECUTED. Select the intended WEB database explicitly first.
-- Metadata only: no subscriber rows, email values, credentials or mail transport.
-- This is not a migration or evidence of the schema installed at the hosting.
SELECT DATABASE() AS selected_web_database, VERSION() AS mysql_version,
       @@SESSION.sql_mode AS session_sql_mode;

SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('subscriptors','mailing')
ORDER BY TABLE_NAME;

-- Request INSERT supplies only CORREU and CURRENT_DATE for DATA.
-- Confirmation INSERT supplies only mail; inspect every other required column,
-- default and generated attribute before judging either INSERT compatible.
SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME,
       COLLATION_NAME, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('subscriptors','mailing')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME,
       SUB_PART, INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('subscriptors','mailing')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_SCHEMA,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('subscriptors','mailing')
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

-- Names/timing only, never return trigger bodies or subscriber values.
SELECT EVENT_OBJECT_TABLE, TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('subscriptors','mailing')
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;

-- Checked-in baselines contain mailing.mail VARCHAR(100), id auto-increment,
-- nullable nom/usuari and no UNIQUE(mail). They contain no subscriptors DDL.
-- Do not infer an actual ledger schema, uniqueness, transactional MyISAM
-- behavior or successful confirmation from those dated source files.
