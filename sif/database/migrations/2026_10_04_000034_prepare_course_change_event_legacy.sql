-- UC-006 / UC-071 migration-order repair.
-- 2026_09_15_000003 created a legacy table named course_change_event with
-- UUID_CHANGE. The canonical 2026_10_04_000035 migration needs the same name
-- for the new UUID_EVENT orchestration aggregate. This additive migration is
-- intentionally named 000034_* so MigrationRunner executes it before 000035,
-- without changing the SHA of any already-applied migration.

SET @cc_table_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event'
);

SET @cc_has_uuid_change := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event'
      AND COLUMN_NAME = 'UUID_CHANGE'
);

SET @cc_has_uuid_event := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event'
      AND COLUMN_NAME = 'UUID_EVENT'
);

SET @cc_legacy_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event_legacy_20260915'
);

SET @cc_prepare_sql := CASE
    WHEN @cc_table_exists = 1
      AND @cc_has_uuid_change = 1
      AND @cc_has_uuid_event = 0
      AND @cc_legacy_exists = 0
    THEN 'RENAME TABLE course_change_event TO course_change_event_legacy_20260915'
    ELSE 'SELECT 1'
END;

PREPARE cc_prepare_stmt FROM @cc_prepare_sql;
EXECUTE cc_prepare_stmt;
DEALLOCATE PREPARE cc_prepare_stmt;
