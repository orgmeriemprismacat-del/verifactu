-- A native receipt/refund can allocate to multiple original fiscal roots.
-- Preserve uniqueness within each root and all existing rows and hashes.
SET @uc004_event_scope_ddl = (
    SELECT IF(COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'EVENT_UUID',
        'ALTER TABLE uc004_multiline_economic_event DROP INDEX uq_uc004_multiline_event, ADD UNIQUE KEY uq_uc004_multiline_event (UUID_FACTURA, EVENT_UUID)',
        'SELECT 1')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'uc004_multiline_economic_event'
      AND INDEX_NAME = 'uq_uc004_multiline_event'
);
PREPARE uc004_event_scope_stmt FROM @uc004_event_scope_ddl;
EXECUTE uc004_event_scope_stmt;
DEALLOCATE PREPARE uc004_event_scope_stmt;
