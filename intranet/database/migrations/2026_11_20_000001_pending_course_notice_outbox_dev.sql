-- INTRA_DEV only. CANDIDATE / NOT EXECUTED.
-- Durable, separate academic notice intents. No SMTP, no fiscal queue,
-- no payment writes, no changes to WEB.inscripcions.
-- DBA: verify environment, snapshot/backup, minimum grants and rollback.
-- Unique notice_key enforces one student intent per enrollment+edition.
-- Deliberately no IF NOT EXISTS: a repeat or pre-existing wrong schema must stop.
USE intra_dev;

SELECT DATABASE() AS target_db,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_pending_course_notice_outbox') AS already_exists,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('apartats','usuaris')
     AND ENGINE='InnoDB') AS required_innodb_tables;

-- No INSERT into apartats: SEND permission remains governed by the existing
-- URL /cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php.
-- Existing ROLS_ENVIAR_MSG must be reviewed by Secretariat before activation.
CREATE TABLE intra_pending_course_notice_outbox (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    IDEMPOTENCY_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ID_INSC INT UNSIGNED NOT NULL,
    COURSE_CODE VARCHAR(32) COLLATE utf8mb4_bin NOT NULL,
    EDITION_YEAR SMALLINT UNSIGNED NOT NULL,
    EDITION_MONTH TINYINT UNSIGNED NOT NULL,
    RECIPIENT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CREATED_BY VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    STUDENT_STATUS ENUM(
      'QUEUED','HOLD_PAYMENT_LINK','HOLD_REVIEW',
      'CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED'
    ) NOT NULL,
    SECRETARIA_STATUS ENUM(
      'WAIT_STUDENT','QUEUED','CLAIMED','QA_QUEUED','QA_CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED'
    ) NOT NULL DEFAULT 'WAIT_STUDENT',
    REASON_CODE VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STUDENT_ATTEMPTS TINYINT UNSIGNED NOT NULL DEFAULT 0,
    SECRETARIA_ATTEMPTS TINYINT UNSIGNED NOT NULL DEFAULT 0,
    STUDENT_CLAIMED_AT DATETIME(6) DEFAULT NULL,
    STUDENT_ACCEPTED_AT DATETIME(6) DEFAULT NULL,
    SECRETARIA_CLAIMED_AT DATETIME(6) DEFAULT NULL,
    SECRETARIA_ACCEPTED_AT DATETIME(6) DEFAULT NULL,
    LAST_ERROR_CODE VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY UQ_INTRA_COURSE_NOTICE_KEY (IDEMPOTENCY_KEY),
    KEY IDX_INTRA_COURSE_NOTICE_STUDENT (STUDENT_STATUS,CREATED_AT),
    KEY IDX_INTRA_COURSE_NOTICE_SECRETARIA (SECRETARIA_STATUS,CREATED_AT),
    KEY IDX_INTRA_COURSE_NOTICE_SCOPE (ID_INSC,EDITION_YEAR,EDITION_MONTH,COURSE_CODE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Operational preflight must return exactly one matching InnoDB table.
-- Do not activate the feature if an existing table has different columns/keys.
SELECT TABLE_NAME,ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_pending_course_notice_outbox';
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_pending_course_notice_outbox'
ORDER BY ORDINAL_POSITION;
SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_pending_course_notice_outbox'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;

-- Grants for a dedicated DB user must be supplied separately by the operator:
-- SELECT, INSERT on this ONE table. No UPDATE/DELETE/ALTER/SMTP permissions
-- granted in this phase. Future worker gets a distinct, audited credential.
-- This migration does NOT create users or enable any runtime flags.
