-- UC-069 fiscal acceptance schema readiness (READ ONLY; MySQL 8).
-- Execute against the target SIF schema using an account with INFORMATION_SCHEMA
-- visibility. Does not change data, schema, session variables or feature gates.
-- Every requirement must return PASS. Lack of metadata privileges may report FAIL.
-- Results are NOT evidence of data consistency, locks, transaction rollback,
-- deployment, AEAT acceptance or a live HTTP release.

SELECT 'billing_history_innodb' AS requirement,
       IF(EXISTS (
           SELECT 1 FROM information_schema.TABLES
           WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'billing_profile_history'
             AND ENGINE = 'InnoDB'
       ), 'PASS', 'FAIL') AS result
UNION ALL
SELECT 'sif_audit_innodb',
       IF(EXISTS (
           SELECT 1 FROM information_schema.TABLES
           WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'sif_audit_event'
             AND ENGINE = 'InnoDB'
       ), 'PASS', 'FAIL')
UNION ALL
SELECT 'billing_profile_required_columns',
       IF((
           SELECT COUNT(DISTINCT COLUMN_NAME)
             FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'billing_profile_history'
              AND COLUMN_NAME IN (
                  'UUID_PROFILE_VERSION', 'SUBJECT_TYPE', 'SUBJECT_ID',
                  'VERSION_NO', 'BILLING_SNAPSHOT_JSON', 'SNAPSHOT_HASH',
                  'VALID_FROM', 'CHANGE_REASON', 'ACTOR_ID', 'CORRELATION_ID'
              )
       ) = 10, 'PASS', 'FAIL')
UNION ALL
SELECT 'billing_profile_version_unique',
       IF(EXISTS (
           SELECT 1 FROM (
               SELECT INDEX_NAME, NON_UNIQUE,
                      GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
                 FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'billing_profile_history'
                GROUP BY INDEX_NAME, NON_UNIQUE
           ) AS ix
           WHERE ix.NON_UNIQUE = 0
             AND ix.indexed_columns = 'SUBJECT_TYPE,SUBJECT_ID,VERSION_NO'
       ), 'PASS', 'FAIL')
UNION ALL
SELECT 'billing_profile_snapshot_json',
       IF(EXISTS (
           SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'billing_profile_history'
              AND COLUMN_NAME = 'BILLING_SNAPSHOT_JSON'
              AND DATA_TYPE = 'json'
       ), 'PASS', 'FAIL')
UNION ALL
SELECT 'billing_profile_hash_length',
       IF(EXISTS (
           SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'billing_profile_history'
              AND COLUMN_NAME = 'SNAPSHOT_HASH'
              AND DATA_TYPE = 'char'
              AND CHARACTER_MAXIMUM_LENGTH = 64
       ), 'PASS', 'FAIL')
UNION ALL
SELECT 'sif_audit_required_columns',
       IF((
           SELECT COUNT(DISTINCT COLUMN_NAME)
             FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'sif_audit_event'
              AND COLUMN_NAME IN (
                  'UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID',
                  'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID',
                  'SOURCE_CHANNEL', 'SOURCE_ENVIRONMENT', 'ACTOR_TYPE',
                  'ACTOR_ID', 'ACTOR_ROLE', 'AFTER_HASH', 'CHANGESET_JSON'
              )
       ) = 14, 'PASS', 'FAIL')
UNION ALL
SELECT 'sif_audit_hash_length',
       IF(EXISTS (
           SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'sif_audit_event'
              AND COLUMN_NAME = 'AFTER_HASH'
              AND DATA_TYPE = 'char'
              AND CHARACTER_MAXIMUM_LENGTH = 64
       ), 'PASS', 'FAIL');
