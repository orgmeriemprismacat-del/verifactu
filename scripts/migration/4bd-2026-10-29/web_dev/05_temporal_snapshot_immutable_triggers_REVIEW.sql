-- WEB_DEV ADDITIVE PHASE FROM CANONICAL SOURCE; NOT AUTO-RUN.
-- Original web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql (Git blob 22d9b90a2153ff644705e50464af8844689b319c).
-- This file is intentionally review-only: check triggers/index and MySQL8 grants first.
USE `web_dev`;

-- UC-020c / WEB: immutable commercial evidence once inserted.
-- AUTHORISED DBA-ONLY migration. NOT executed by code review.
-- Apply AFTER 2026_10_16_course_enrollment_temporal_snapshot.sql and BEFORE
-- enabling WEB_COURSE_TEMPORAL_PROMOTION_ENABLED. Validate DATABASE(),
-- engine, backups, grants and both triggers during the deployment gate.
--
-- These are intentionally CREATE-only statements. Do not DROP/REPLACE an
-- existing trigger automatically. A repeated migration stops on duplicate
-- trigger name; an operator must inspect the existing trigger first.
--
-- No DELIMITER / BEGIN ... END block is needed: each trigger consists of
-- exactly one SIGNAL statement, compatible with MySQL 8 statement execution.
CREATE TRIGGER trg_uc020c_temporal_no_update
BEFORE UPDATE ON course_enrollment_temporal_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_TEMPORAL_SNAPSHOT_IMMUTABLE_UPDATE';

CREATE TRIGGER trg_uc020c_temporal_no_delete
BEFORE DELETE ON course_enrollment_temporal_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_TEMPORAL_SNAPSHOT_IMMUTABLE_DELETE';

-- DBA postflight (READ ONLY). Both exact triggers must be present, BEFORE,
-- in the intended WEB schema; name alone is not evidence of correct bodies.
SELECT DATABASE() AS reviewed_database;
SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING,
       ACTION_STATEMENT
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'course_enrollment_temporal_snapshot'
  AND TRIGGER_NAME IN ('trg_uc020c_temporal_no_update',
                       'trg_uc020c_temporal_no_delete')
ORDER BY TRIGGER_NAME;

-- Deployment also restricts WEB PHP users to SELECT/INSERT on this table,
-- never UPDATE/DELETE/ALTER/TRIGGER/DROP; SIF's legacy WEB reader has SELECT
-- only. Review actual GRANTs manually with the hosting administrator.
-- TRUNCATE and DROP TABLE are DDL and do NOT fire DELETE row triggers.
-- Therefore no application account may have DROP privilege via a global,
-- schema-level, role or table grant. A narrow table GRANT does not cancel a
-- broader inherited grant: review effective privileges, not just this table.
-- INFO_SCHEMA.TRIGGERS metadata is DBA-only: reading it requires TRIGGER
-- privilege, which the WEB PHP runtime MUST NOT receive for this purpose.
-- SQL triggers cannot protect against a privileged operator dropping them.
-- No historic backfill, UPDATE, DELETE, FTP, or flag change in this file.
