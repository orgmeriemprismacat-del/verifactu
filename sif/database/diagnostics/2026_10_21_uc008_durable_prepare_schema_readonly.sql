-- UC-008 candidate, READ-ONLY schema inspection for proposed durable preparation.
-- 2026-10-21. DO NOT run against a live database without explicit authorization.
-- No CREATE, ALTER, INSERT, UPDATE, DELETE, flags or data fixes in this file.
-- This is metadata only, not a gate or an attestation of implementation.
--
-- Intended database if a future test is authorized: dedicated sif_dev.
-- Note: absence is expected until architecture and schema are approved.
SELECT
    DATABASE() AS inspected_schema,
    TABLE_NAME,
    ENGINE,
    TABLE_COLLATION,
    CREATE_TIME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('sif_incident_command_prepare', 'sif_incident_action', 'errors_verifactu')
ORDER BY TABLE_NAME;

SELECT
    TABLE_NAME,
    COLUMN_NAME,
    ORDINAL_POSITION,
    DATA_TYPE,
    COLUMN_TYPE,
    IS_NULLABLE,
    COLUMN_DEFAULT,
    CHARACTER_SET_NAME,
    COLLATION_NAME,
    EXTRA,
    GENERATION_EXPRESSION
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('sif_incident_command_prepare', 'sif_incident_action', 'errors_verifactu')
  AND (
      TABLE_NAME = 'sif_incident_command_prepare'
      OR COLUMN_NAME IN ('ID', 'INCIDENT_ID', 'UUID_ACTION', 'ACTOR_ID',
                         'CORRELATION_ID', 'IDEMPOTENCY_KEY', 'ACTION_TYPE',
                         'PAYLOAD_HASH', 'PAYLOAD_SHA256', 'DISPATCH_CLAIMED_AT', 'COMPLETED_AT')
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT
    TABLE_NAME,
    INDEX_NAME,
    NON_UNIQUE,
    SEQ_IN_INDEX,
    COLUMN_NAME,
    SUB_PART,
    COLLATION,
    INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('sif_incident_command_prepare', 'sif_incident_action')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- No incident rows, actor values, HMAC keys or payloads are retrieved.
