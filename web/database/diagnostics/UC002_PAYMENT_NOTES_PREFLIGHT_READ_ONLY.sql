-- UC-002 notes-only WEB writer — read-only deployment preflight.
-- Run only on an intentionally selected WEB DEV/PRE DB, not gestio PROD.
-- This is NOT a grant command or a migration; nothing is changed.
SELECT DATABASE() AS ACTUAL_WEB_SCHEMA,
       CURRENT_USER() AS EFFECTIVE_MYSQL_ACCOUNT,
       @@version AS MYSQL_VERSION;

SELECT TABLE_NAME, ENGINE
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('inscripcions', 'uc002_payment_note_command',
                     'uc002_payment_note_outbox')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (TABLE_NAME = 'inscripcions'
      AND COLUMN_NAME IN ('ID', 'pag_observacions', 'forma_pagament'))
    OR (TABLE_NAME = 'uc002_payment_note_command'
      AND COLUMN_NAME IN ('COMMAND_UUID', 'ID_INSC', 'ACTOR_SHA256',
                          'ACTION', 'INTENT_SHA256', 'BEFORE_SHA256',
                          'AFTER_SHA256', 'CREATED_AT'))
    OR (TABLE_NAME = 'uc002_payment_note_outbox'
      AND COLUMN_NAME IN ('COMMAND_UUID', 'ID_INSC', 'NOTES_SHA256',
                          'STATUS', 'CREATED_AT'))
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, COLUMN_NAME
FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('uc002_payment_note_command','uc002_payment_note_outbox')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('uc002_payment_note_command','uc002_payment_note_outbox')
ORDER BY TABLE_NAME, CONSTRAINT_NAME;

-- Inspect SHOW GRANTS separately with DBA and confirm no other schemas,
-- economic columns, DDL or unrestricted WEB UPDATE privilege is granted.
-- A query returning rows does NOT prove the expected data/ACL/locks are valid.
