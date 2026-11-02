-- UC-125 missing request ledger: CANDIDATE / PROPOSED / NOT EXECUTED.
-- Not an approved production schema and not a full newsletter/consent model.
-- Source-grounded contract: existing request INSERT supplies CORREU and
-- CURRENT_DATE for DATA; the original confirmation writes only mailing.mail.
-- Proposed storage: VARCHAR(100) matches checked-in mailing.mail capacity;
-- DATE matches CURRENT_DATE; InnoDB/utf8mb4 follows the newer WEB candidates.
-- No checked-in DDL establishes the original subscriptors types or indexes.
-- No ID, UNIQUE, token, subscription-master table or history backfill is added.
-- No change to mailing, an existing ledger, baseline imports or subscriber data.
--
-- Operator review only, after the separate metadata preflight and a reviewed
-- backup/change window. Never run automatically from PHP, packaging or tests.
-- Select web_dev or web_pre explicitly; production gestio/web is excluded.
-- If subscriptors already exists (including a view), stop and reconcile its
-- actual DDL. No IF NOT EXISTS masks an incompatible or partial object.
-- DDL implicitly commits. This file does not make legacy MyISAM transactional.

SET @uc125_request_ledger_candidate_ddl = CASE
  WHEN DATABASE() IN ('web_dev','web_pre')
    AND NOT EXISTS (
      SELECT 1 FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptors'
    )
    AND EXISTS (
      SELECT 1 FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mailing' AND TABLE_TYPE='BASE TABLE'
    )
    AND EXISTS (
      SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mailing' AND COLUMN_NAME='mail'
        AND DATA_TYPE='varchar' AND CHARACTER_MAXIMUM_LENGTH>=100
        AND IS_NULLABLE='NO' AND EXTRA=''
    )
  THEN 'CREATE TABLE `subscriptors` (`CORREU` VARCHAR(100) NOT NULL, `DATA` DATE NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
  ELSE 'UC125_REQUEST_LEDGER_CANDIDATE_ABORTED_RUN_PREFLIGHT'
END;

SELECT @uc125_request_ledger_candidate_ddl AS proposed_migration_statement;
-- The abort marker deliberately fails PREPARE before any DDL can execute.
PREPARE uc125_request_ledger_candidate FROM @uc125_request_ledger_candidate_ddl;
EXECUTE uc125_request_ledger_candidate;
DEALLOCATE PREPARE uc125_request_ledger_candidate;

-- Run the same read-only preflight afterwards and retain before/after metadata.
-- The runtime still needs its own schema checks; this candidate proves neither
-- email ownership nor SMTP delivery, current consent, deployment or cutover.
