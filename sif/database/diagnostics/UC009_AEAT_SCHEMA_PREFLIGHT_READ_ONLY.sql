-- UC-009 / MySQL 8: READ ONLY physical-schema gate for AEAT queue and reconciliation.
-- Execute in phpMyAdmin after deliberately selecting the intended schema.
-- Requires SELECT privilege on information_schema only. No user data reads.
-- NEVER executes DDL/DML, migrations, callbacks, worker or SOAP.
-- Save PASS/FAIL result sets privately with schema, environment and Git HEAD.
-- If any row is FAIL: DO NOT activate UC-009, migrate automatically or retry AEAT.

SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version,
       NOW() AS inspected_at, CASE
         WHEN DATABASE() IS NULL THEN 'FAIL_NO_SCHEMA_SELECTED'
         WHEN SUBSTRING_INDEX(VERSION(), '.', 1) = '8' THEN 'PASS_MYSQL8'
         ELSE 'FAIL_EXPECTED_MYSQL8'
       END AS result;

WITH required_tables AS (
    SELECT 'factura_registres' AS table_name UNION ALL
    SELECT 'fiscal_queue' UNION ALL
    SELECT 'aeat_submission_attempt' UNION ALL
    SELECT 'aeat_worker_state'
)
SELECT 'TABLE_ENGINE' AS check_type, r.table_name, COALESCE(t.ENGINE, 'MISSING') AS observed,
       CASE WHEN t.ENGINE = 'InnoDB' AND t.TABLE_TYPE = 'BASE TABLE'
            THEN 'PASS' ELSE 'FAIL' END AS result
FROM required_tables r
LEFT JOIN information_schema.TABLES t
    ON t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = r.table_name
ORDER BY r.table_name;

-- Types checked against the reviewed bootstrap + additive migrations.
-- MySQL information_schema DATA_TYPE normalizes case/width, so INT(11) is INT.
WITH required_columns AS (
    SELECT 'factura_registres' AS table_name, 'ID' AS column_name, 'bigint' AS expected_type UNION ALL
    SELECT 'factura_registres', 'UUID_FACTURA', 'char' UNION ALL
    SELECT 'factura_registres', 'FISCAL_ORDER', 'bigint' UNION ALL
    SELECT 'factura_registres', 'HASH_FACT', 'char' UNION ALL
    SELECT 'factura_registres', 'HASH_FACT_ANT', 'char' UNION ALL
    SELECT 'factura_registres', 'PAYLOAD_JSON', 'json' UNION ALL
    SELECT 'fiscal_queue', 'ID', 'bigint' UNION ALL
    SELECT 'fiscal_queue', 'UUID_FACTURA', 'char' UNION ALL
    SELECT 'fiscal_queue', 'IDEMPOTENCY_KEY', 'varchar' UNION ALL
    SELECT 'fiscal_queue', 'PAYLOAD_JSON', 'json' UNION ALL
    SELECT 'fiscal_queue', 'STATUS', 'varchar' UNION ALL
    SELECT 'fiscal_queue', 'ATTEMPTS', 'int' UNION ALL
    SELECT 'fiscal_queue', 'CLAIM_TOKEN', 'char' UNION ALL
    SELECT 'fiscal_queue', 'LOCKED_AT', 'datetime' UNION ALL
    SELECT 'aeat_submission_attempt', 'ID', 'bigint' UNION ALL
    SELECT 'aeat_submission_attempt', 'UUID_ATTEMPT', 'char' UNION ALL
    SELECT 'aeat_submission_attempt', 'FACTURA_REGISTRE_ID', 'bigint' UNION ALL
    SELECT 'aeat_submission_attempt', 'FISCAL_QUEUE_ID', 'bigint' UNION ALL
    SELECT 'aeat_submission_attempt', 'ATTEMPT_NO', 'int' UNION ALL
    SELECT 'aeat_submission_attempt', 'ENVIRONMENT', 'varchar' UNION ALL
    SELECT 'aeat_submission_attempt', 'ENDPOINT_CODE', 'varchar' UNION ALL
    SELECT 'aeat_submission_attempt', 'RELEASE_ID', 'varchar' UNION ALL
    SELECT 'aeat_submission_attempt', 'REQUEST_HASH', 'char' UNION ALL
    SELECT 'aeat_submission_attempt', 'EVIDENCE_ID', 'varchar' UNION ALL
    SELECT 'aeat_submission_attempt', 'EVIDENCE_RESPONSE_SHA256', 'char' UNION ALL
    SELECT 'aeat_submission_attempt', 'EVIDENCE_HTTP_STATUS', 'int' UNION ALL
    SELECT 'aeat_submission_attempt', 'RESPONSE_JSON', 'json' UNION ALL
    SELECT 'aeat_submission_attempt', 'RESPONSE_CODE', 'varchar' UNION ALL
    SELECT 'aeat_submission_attempt', 'RESPONSE_CSV', 'varchar' UNION ALL
    SELECT 'aeat_submission_attempt', 'STATUS', 'varchar' UNION ALL
    SELECT 'aeat_worker_state', 'ID', 'tinyint' UNION ALL
    SELECT 'aeat_worker_state', 'NEXT_SEND_AT', 'datetime'
)
SELECT 'REQUIRED_COLUMN' AS check_type, r.table_name, r.column_name,
       r.expected_type, COALESCE(c.DATA_TYPE, 'MISSING') AS actual_type,
       CASE WHEN c.DATA_TYPE = r.expected_type THEN 'PASS' ELSE 'FAIL' END AS result
FROM required_columns r
LEFT JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = r.table_name
 AND c.COLUMN_NAME = r.column_name
ORDER BY r.table_name, r.column_name;

-- These are logical unique-key contracts, not merely existence of named indexes.
WITH required_unique AS (
    SELECT 'aeat_submission_attempt' AS table_name,
           'FACTURA_REGISTRE_ID,ATTEMPT_NO' AS ordered_columns UNION ALL
    SELECT 'aeat_submission_attempt', 'UUID_ATTEMPT' UNION ALL
    SELECT 'aeat_submission_attempt', 'EVIDENCE_ID' UNION ALL
    SELECT 'fiscal_queue', 'IDEMPOTENCY_KEY' UNION ALL
    SELECT 'factura_registres', 'FISCAL_ORDER'
),
actual_unique AS (
    SELECT TABLE_NAME, INDEX_NAME,
           GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS ordered_columns
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0
    GROUP BY TABLE_NAME, INDEX_NAME
)
SELECT 'UNIQUE_KEY' AS check_type, r.table_name, r.ordered_columns,
       CASE WHEN EXISTS (
           SELECT 1 FROM actual_unique a
           WHERE a.TABLE_NAME = r.table_name
             AND a.ordered_columns = r.ordered_columns
       ) THEN 'PASS' ELSE 'FAIL' END AS result
FROM required_unique r
ORDER BY r.table_name, r.ordered_columns;

WITH required_fk AS (
    SELECT 'aeat_submission_attempt' AS table_name,
           'FACTURA_REGISTRE_ID' AS column_name,
           'factura_registres' AS referenced_table,
           'ID' AS referenced_column UNION ALL
    SELECT 'aeat_submission_attempt', 'FISCAL_QUEUE_ID', 'fiscal_queue', 'ID' UNION ALL
    SELECT 'fiscal_queue', 'UUID_FACTURA', 'factura', 'UUID_FACTURA' UNION ALL
    SELECT 'factura_registres', 'UUID_FACTURA', 'factura', 'UUID_FACTURA'
)
SELECT 'FOREIGN_KEY' AS check_type, r.table_name, r.column_name,
       r.referenced_table, r.referenced_column,
       CASE WHEN EXISTS (
           SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k
           WHERE k.TABLE_SCHEMA = DATABASE()
             AND k.TABLE_NAME = r.table_name
             AND k.COLUMN_NAME = r.column_name
             AND k.REFERENCED_TABLE_NAME = r.referenced_table
             AND k.REFERENCED_COLUMN_NAME = r.referenced_column
       ) THEN 'PASS' ELSE 'FAIL' END AS result
FROM required_fk r
ORDER BY r.table_name, r.column_name;

-- Physical uniqueness of ATTEMPT_NO is per fiscal REGISTRATION, not per queue.
-- Do NOT reinterpret this report as proof that queue attempts cannot tie:
-- AeatLatestSubmissionAttemptGuard still locks two rows and must fail-closed.
-- No SELECT from fiscal_queue, factura or aeat_submission_attempt data.
