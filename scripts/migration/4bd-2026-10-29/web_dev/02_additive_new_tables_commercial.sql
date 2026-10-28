-- SNAPSHOT-CANDIDATE: web_dev 2026-10-28, step 02 AFTER 01.
-- Not a replacement for canonical web/database/migrations, but a snapshot-specific assembly.
-- DO NOT EXECUTE without preflight, confirmation of blank target tables and backup.
-- Strictly DEV, never execute if any of these tables already exists with divergent shape.
USE `web_dev`;

-- ===== 2026_10_16_usoc_enrollment_contract_quote.sql | source blob 43cc98aa52767084b95011184ea48efc03052cbf =====
-- UC-019 / UC-019a / UC-019b — WEB-owned approved contract price.
-- TECHNICAL CANDIDATE: NOT APPLIED. Requires schema/approval workflow review.
-- A different business operation is needed to approve/import contractual quotes.
-- Never infer these rows from TIPUS_DESC=4 or from affiliate-discount tariff.
-- Amounts stored in euros, exact DECIMAL(12,2); times stored in UTC.
-- No invoice, fiscal, Redsys or SIF write in this migration.

CREATE TABLE IF NOT EXISTS usoc_enrollment_contract_quote (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    ID_PREU BIGINT NOT NULL,
    COURSE_YEAR SMALLINT UNSIGNED NOT NULL,
    COURSE_MONTH VARCHAR(20) NOT NULL,
    COURSE_CODE VARCHAR(80) NOT NULL,
    CONTRACT_REF VARCHAR(180) NOT NULL,
    APPROVAL_REF VARCHAR(180) NOT NULL,
    APPROVED_BY VARCHAR(120) NOT NULL,
    APPROVED_AT DATETIME(6) NOT NULL,
    VALID_UNTIL DATETIME(6) NULL,
    BASE_AMOUNT DECIMAL(12,2) NOT NULL,
    DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
    CONTRACT_AMOUNT DECIMAL(12,2) NOT NULL,
    STUDENT_AMOUNT DECIMAL(12,2) NOT NULL,
    ENTITY_AMOUNT DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_usoc_quote_inscription (ID_INSC),
    KEY idx_usoc_quote_idpag_price (IDPAG, ID_PREU),
    CONSTRAINT chk_usoc_quote_ids CHECK (ID_INSC > 0 AND IDPAG > 0 AND ID_PREU > 0),
    CONSTRAINT chk_usoc_quote_amounts CHECK (
        BASE_AMOUNT > 0 AND DISCOUNT_AMOUNT > 0
        AND BASE_AMOUNT > DISCOUNT_AMOUNT
        AND CONTRACT_AMOUNT = BASE_AMOUNT - DISCOUNT_AMOUNT
        AND STUDENT_AMOUNT = 10.00
        AND ENTITY_AMOUNT > 0
        AND CONTRACT_AMOUNT = STUDENT_AMOUNT + ENTITY_AMOUNT
    ),
    CONSTRAINT chk_usoc_quote_validity CHECK (
        VALID_UNTIL IS NULL OR VALID_UNTIL > APPROVED_AT
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only revocation; do not UPDATE approved amounts in place.
CREATE TABLE IF NOT EXISTS usoc_enrollment_quote_revocation (
    QUOTE_ID BIGINT UNSIGNED NOT NULL,
    REVOCATION_REF VARCHAR(180) NOT NULL,
    REVOKED_BY VARCHAR(120) NOT NULL,
    REVOKED_AT DATETIME(6) NOT NULL,
    PRIMARY KEY (QUOTE_ID),
    CONSTRAINT fk_usoc_quote_revocation FOREIGN KEY (QUOTE_ID)
        REFERENCES usoc_enrollment_contract_quote (ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Deployment gate, not performed: approve a separate authorized admin writer
-- and DB grants (PAY reader SELECT only; WEB approver INSERT; never UPDATE
-- approved amounts). Historical inscripcions remain without quotes until
-- each agreement/edition/discount is independently corroborated.


-- ===== 2026_10_16_usoc_secretary_denial_offer.sql | source blob 98b6f04243be6bf5614c17e34ccf166f4bd1ebb0 =====
-- PREPARED ONLY. Not executed; authorized DEV schema review required.
-- Same WEB InnoDB transaction as inscripcions repricing, insert-only lineage.
CREATE TABLE usoc_secretary_denial_offer (
 ID_INSC BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 IDPAG BIGINT UNSIGNED NOT NULL,
 REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 ORIGINAL_MODEL VARCHAR(32) CHARACTER SET ascii NOT NULL,
 ORIGINAL_AMOUNT DECIMAL(12,2) NOT NULL,
 COURSE_YEAR INT NOT NULL,
 COURSE_MONTH VARCHAR(32) NOT NULL,
 COURSE_CODE VARCHAR(64) NOT NULL,
 ID_PREU BIGINT UNSIGNED NOT NULL,
 TARGET_TYPE TINYINT UNSIGNED NOT NULL,
 BASE_AMOUNT DECIMAL(12,2) NOT NULL,
 DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
 NET_AMOUNT DECIMAL(12,2) NOT NULL,
 CREATED_AT TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_usoc_denial_request (REQUEST_ID),
 CONSTRAINT chk_usoc_denial_model CHECK (ORIGINAL_MODEL IN ('AFFILIATE_DISCOUNT','ENTITY_FINANCING')),
 CONSTRAINT chk_usoc_denial_amounts CHECK (BASE_AMOUNT > 0 AND NET_AMOUNT > 0 AND BASE_AMOUNT - DISCOUNT_AMOUNT = NET_AMOUNT),
 CONSTRAINT chk_usoc_denial_type CHECK ((TARGET_TYPE = 0 AND DISCOUNT_AMOUNT = 0) OR (TARGET_TYPE = 1 AND DISCOUNT_AMOUNT > 0))
) ENGINE=InnoDB;
-- Runtime writer: SELECT + INSERT on this table, no UPDATE/DELETE;
-- inscripcions UPDATE restricted to VALID_DESC,TIPUS_DESC,A_PAGAR,USOC_PAYMENT_MODEL,ENTITAT.
-- Existing quote/history tables are never changed or revoked by this migration.


-- ===== 2026_10_17_000116_discount_documentary_projection.sql | source blob 26e405fb2c2d8208da40e3146acbaefdf5a231bb =====
-- UC-116 additive preparation only. DO NOT execute without separate approval.
-- No document bytes, personal names, diagnoses, secrets, or URLs.
CREATE TABLE IF NOT EXISTS discount_documentary_projection (
    REQUEST_ID VARCHAR(120) NOT NULL PRIMARY KEY,
    UUID_VALIDATION CHAR(36) NOT NULL,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    ORIGINAL_TYPE SMALLINT NOT NULL,
    ORIGINAL_AMOUNT DECIMAL(12,2) NOT NULL,
    DECISION VARCHAR(20) NOT NULL,
    TARGET_TYPE SMALLINT NOT NULL,
    BASE_AMOUNT DECIMAL(12,2) NOT NULL,
    TARGET_AMOUNT DECIMAL(12,2) NOT NULL,
    STATE VARCHAR(40) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_uc116_documentary_enrollment (ID_INSC),
    KEY idx_uc116_documentary_state (STATE,CREATED_AT),
    CONSTRAINT chk_uc116_documentary_decision CHECK (DECISION IN ('APPROVED','REJECTED')),
    CONSTRAINT chk_uc116_documentary_state CHECK (STATE IN ('APPLIED','AWAITING_RECONFIRMATION')),
    CONSTRAINT chk_uc116_documentary_target CHECK (TARGET_TYPE IN (0,1,5,6,7,8))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_17_000117_uc116_documentary_acceptance.sql | source blob 2dd9a8834a640a78a7d6a001f53a0b76b783a558 =====
-- UC-116 additive, NOT executed. Web-owned acceptance checkpoint.
-- Does not alter fiscal records, invoices, settled receipts or legacy proof bytes.
CREATE TABLE IF NOT EXISTS discount_documentary_acceptance (
    ID_INSC BIGINT NOT NULL PRIMARY KEY,
    IDPAG BIGINT NOT NULL,
    REQUEST_ID VARCHAR(120) NOT NULL,
    REVIEW_REQUEST_ID VARCHAR(120) NOT NULL,
    UUID_VALIDATION CHAR(36) NOT NULL,
    RECEIPT_REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CAPABILITY_KIND VARCHAR(24) NOT NULL DEFAULT 'UC107_REQUEST',
    ORIGINAL_TYPE SMALLINT NOT NULL,
    TARGET_TYPE SMALLINT NOT NULL,
    ORIGINAL_AMOUNT DECIMAL(12,2) NOT NULL,
    TARGET_AMOUNT DECIMAL(12,2) NOT NULL,
    ACCEPTED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_uc116_accept_request (REQUEST_ID),
    KEY idx_uc116_accept_idpag (IDPAG),
    CONSTRAINT chk_uc116_capability_kind CHECK (CAPABILITY_KIND IN ('UC107_REQUEST','AUDITED_REISSUE')),
    CONSTRAINT chk_uc116_accept_target CHECK (TARGET_TYPE IN (0,1)),
    CONSTRAINT chk_uc116_accept_original CHECK (ORIGINAL_TYPE IN (5,6,7,8))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_17_course_enrollment_stacked_coupon_snapshot.sql | source blob 72212cbd86505220dc601f417a4c897b59927be9 =====
-- UC-020c / DEC-UC020C-2026-10-17-02.
-- Additive, WEB-only composite commercial proof for an approved ACUM=1
-- temporal + unique-code combination. NOT EXECUTED.
-- Depends on 2026_10_16_course_enrollment_temporal_snapshot.sql and
-- the corresponding non-mutating source validation and CAS claim from #967.
-- Do NOT enable a feature flag based only on this DDL.
--
-- This table MUST be inserted once in the original UC-107 InnoDB enrollment
-- transaction AFTER a successful unique-code claim and the temporal snapshot,
-- and BEFORE the durable confirmation receipt/COMMIT. The PAY reader must be
-- SELECT-only and fail closed if either related proof is missing or mismatched.
CREATE TABLE IF NOT EXISTS course_enrollment_stacked_coupon_snapshot (
  ID_INSC INT NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  TEMPORAL_RULE_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COUPON_ROW_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  QUOTE_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COUPON_ID INT NOT NULL,
  COUPON_CODE VARCHAR(25)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COUPON_ACUM TINYINT NOT NULL,
  COUPON_MODE TINYINT NOT NULL,
  COUPON_PERCENT INT DEFAULT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  TEMPORAL_NET_AMOUNT DECIMAL(12,2) NOT NULL,
  TEMPORAL_DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  COUPON_BASIS_AMOUNT DECIMAL(12,2) NOT NULL,
  COUPON_DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  TOTAL_DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  FINAL_NET_AMOUNT DECIMAL(12,2) NOT NULL,
  COMPOSITE_FINGERPRINT CHAR(64)
      CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID_INSC),
  KEY idx_course_stack_idpag (IDPAG),
  CONSTRAINT chk_course_stack_acum CHECK (COUPON_ACUM = 1),
  CONSTRAINT chk_course_stack_mode CHECK (
      (COUPON_MODE = 0 AND COUPON_PERCENT BETWEEN 1 AND 99)
      OR (COUPON_MODE IN (1,2) AND COUPON_PERCENT IS NULL)
  ),
  CONSTRAINT chk_course_stack_positive CHECK (
      COUPON_ID > 0 AND BASE_AMOUNT > 0 AND TEMPORAL_NET_AMOUNT > 0
      AND TEMPORAL_DISCOUNT_AMOUNT > 0 AND COUPON_DISCOUNT_AMOUNT > 0
      AND TOTAL_DISCOUNT_AMOUNT > 0 AND FINAL_NET_AMOUNT > 0
  ),
  CONSTRAINT chk_course_stack_first CHECK (
      BASE_AMOUNT = TEMPORAL_NET_AMOUNT + TEMPORAL_DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_course_stack_second CHECK (
      COUPON_BASIS_AMOUNT = TEMPORAL_NET_AMOUNT AND
      TEMPORAL_NET_AMOUNT = FINAL_NET_AMOUNT + COUPON_DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_course_stack_total CHECK (
      BASE_AMOUNT = FINAL_NET_AMOUNT + TOTAL_DISCOUNT_AMOUNT AND
      TOTAL_DISCOUNT_AMOUNT =
          TEMPORAL_DISCOUNT_AMOUNT + COUPON_DISCOUNT_AMOUNT
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Separate DBA-authorized step. Do not replace existing triggers or
-- auto-drop them on repeated application; conflicting definitions require
-- investigation and resolution under change control.
CREATE TRIGGER trg_uc020c_stack_no_update
BEFORE UPDATE ON course_enrollment_stacked_coupon_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_STACKED_SNAPSHOT_IMMUTABLE_UPDATE';

CREATE TRIGGER trg_uc020c_stack_no_delete
BEFORE DELETE ON course_enrollment_stacked_coupon_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'UC020C_STACKED_SNAPSHOT_IMMUTABLE_DELETE';

-- DBA postflight: audit bodies, not names alone. Requires TRIGGER privilege
-- for inspection, which must NOT be given to the WEB application account.
SELECT DATABASE() AS reviewed_web_database;
SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING, ACTION_STATEMENT
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'course_enrollment_stacked_coupon_snapshot'
  AND TRIGGER_NAME IN ('trg_uc020c_stack_no_update',
                       'trg_uc020c_stack_no_delete')
ORDER BY TRIGGER_NAME;

-- Check effective privileges (including inherited schema/roles): WEB should
-- only SELECT/INSERT this table, PAY/SIF SELECT, neither DROP nor TRUNCATE.
-- Triggers do NOT protect against a privileged DROP/TRUNCATE TABLE.
-- No backfill of historic enrollments and no actual deployment in this PR.


-- ===== 2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql | source blob c07ea5ce5ff24031daef4313b7baded45fc6502a =====
-- UC-019 / ordinary affiliate discount: WEB-owned, write-once enrollment price.
-- PREPARED ONLY. DO NOT EXECUTE before physical DEV schema/grants review and
-- express migration permission. No historical backfill or PROD modifications.
-- Must be deployed before the WEB enrollment writer calls freeze(), and before
-- PAY/SIF switches to the immutable reader. Keep both release gates OFF.
-- Existing inscripcions with no trusted origin remain REVIEW_REQUIRED, not
-- retroactively certified using present-day preu/descomptes.
-- Requires InnoDB for inscripcions, curs, preu, descomptes and this new table.
CREATE TABLE IF NOT EXISTS usoc_affiliate_enrollment_price_snapshot (
  ID_INSC BIGINT UNSIGNED NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  ID_PREU BIGINT UNSIGNED NOT NULL,
  COURSE_YEAR INT UNSIGNED NOT NULL,
  COURSE_MONTH VARCHAR(20) NOT NULL,
  COURSE_CODE VARCHAR(80) NOT NULL,
  COURSE_HOURS INT UNSIGNED NOT NULL,
  DISCOUNT_REF_ID BIGINT UNSIGNED NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  CREATED_AT TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (ID_INSC),
  UNIQUE KEY uq_uc019_affiliate_idpag (IDPAG),
  CONSTRAINT chk_uc019_affiliate_identity CHECK
    (ID_INSC > 0 AND IDPAG > 0 AND ID_PREU > 0 AND COURSE_YEAR >= 2000
     AND COURSE_HOURS > 0 AND DISCOUNT_REF_ID > 0),
  CONSTRAINT chk_uc019_affiliate_money CHECK
    (BASE_AMOUNT > 0 AND NET_AMOUNT > 0 AND DISCOUNT_AMOUNT > 0
     AND BASE_AMOUNT = DISCOUNT_AMOUNT + NET_AMOUNT),
  CONSTRAINT chk_uc019_affiliate_course CHECK
    (CHAR_LENGTH(COURSE_MONTH) > 0 AND CHAR_LENGTH(COURSE_CODE) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only physically enforced even if a writer receives UPDATE/DELETE
-- privilege by mistake. MySQL 8 CREATE TRIGGER requires one-time migration;
-- examine existing triggers before execution. Do not DROP to redeploy.
DELIMITER $$
CREATE TRIGGER trg_uc019_affiliate_price_no_update
BEFORE UPDATE ON usoc_affiliate_enrollment_price_snapshot
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC019 affiliate price snapshot is immutable';
END$$
CREATE TRIGGER trg_uc019_affiliate_price_no_delete
BEFORE DELETE ON usoc_affiliate_enrollment_price_snapshot
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC019 affiliate price snapshot cannot be deleted';
END$$
DELIMITER ;

-- Permissions, separate authorized operation: WEB insertion-only to this
-- table; PAY/SIF SELECT-only; nobody in WEB runtime gets UPDATE or DELETE.
-- DBA postflight must check both triggers, InnoDB, unique indexes, grants,
-- strict SQL mode, curs/preu/descomptes scope, and two-session concurrency.


-- ===== 2026_10_17_uc020b_pending_documentary_enrollment.sql | source blob d749b0e6d0031f772ff0455694e853f7fca4da2d =====
-- UC-020b: create an independent WEB receipt for provisional course enrollment.
-- PREPARED ONLY, NOT APPLIED. Requires MySQL 8 and WEB.inscripcions InnoDB.
-- This receipt does NOT create an SIF operation or validation case, reserve
-- capacity, send mail, create an IDPAG, authorize payment, or issue an invoice.
-- No DNI, name, email, private documentary reason, filename or proof bytes.
CREATE TABLE IF NOT EXISTS uc020b_pending_enrollment_request (
  REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACADEMIC_KEY VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ID_INSC INT NOT NULL,
  QUOTE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  DISCOUNT_TYPE TINYINT UNSIGNED NOT NULL,
  GROSS_AMOUNT DECIMAL(10,2) NOT NULL,
  NET_AMOUNT DECIMAL(10,2) NOT NULL,
  CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (REQUEST_HASH),
  UNIQUE KEY uq_uc020b_pending_academic (ACADEMIC_KEY),
  UNIQUE KEY uq_uc020b_pending_insc (ID_INSC),
  CONSTRAINT chk_uc020b_pending_type CHECK (DISCOUNT_TYPE IN (5,6,7,8)),
  CONSTRAINT chk_uc020b_pending_amount CHECK (GROSS_AMOUNT>NET_AMOUNT AND NET_AMOUNT>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_17_uc106_verified_campus_binding.sql | source blob 5757aad358cf296faca28c7176291040fbab2ca5 =====
-- SUPERADA / OBSOLETA PER DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02
-- The user explicitly confirmed that Moodle.username maps automatically to
-- WEB.inscripcions.USUARI, as it did in the original student portal.
-- NO APLICAR: this former table was an unapproved manual identity gate.
-- Historical DDL is preserved below only as SQL comments for provenance.
-- No CREATE/ALTER/DROP executed; no existing database objects are removed.
-- Original historical blob: 43ae136989621424309e1da140bbb31c23ee605d
--
-- [OBSOLETE] -- UC-106: explicit enrollment-specific, manually verified Moodle binding.
-- [OBSOLETE] -- STAGED ONLY. NEVER run automatically or populate by DNI/username/email guess.
-- [OBSOLETE] -- Execute against the authorized WEB schema *after* physical schema preflight.
-- [OBSOLETE] -- Existing legacy inscripcions may be MyISAM: do not invent a foreign key.
-- [OBSOLETE] CREATE TABLE uc106_campus_enrollment_binding (
-- [OBSOLETE]   ENROLLMENT_ID BIGINT UNSIGNED NOT NULL,
-- [OBSOLETE]   IDPAG_SNAPSHOT BIGINT UNSIGNED NOT NULL,
-- [OBSOLETE]   WEB_OWNER_SNAPSHOT VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
-- [OBSOLETE]   MOODLE_ORIGIN VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
-- [OBSOLETE]   MOODLE_USER_ID BIGINT UNSIGNED NOT NULL,
-- [OBSOLETE]   STATUS ENUM('PENDING','VERIFIED','REVOKED') NOT NULL DEFAULT 'PENDING',
-- [OBSOLETE]   VERIFICATION_REF_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
-- [OBSOLETE]   VERIFIED_BY VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
-- [OBSOLETE]   VERIFIED_AT DATETIME(6) DEFAULT NULL,
-- [OBSOLETE]   REVOKED_AT DATETIME(6) DEFAULT NULL,
-- [OBSOLETE]   CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
-- [OBSOLETE]   PRIMARY KEY (ENROLLMENT_ID),
-- [OBSOLETE]   INDEX ix_uc106_verified_principal (MOODLE_ORIGIN, MOODLE_USER_ID, STATUS),
-- [OBSOLETE]   CONSTRAINT ck_uc106_binding_verified CHECK (
-- [OBSOLETE]     STATUS <> 'VERIFIED' OR (
-- [OBSOLETE]       VERIFICATION_REF_SHA256 IS NOT NULL
-- [OBSOLETE]       AND VERIFIED_BY IS NOT NULL AND VERIFIED_BY <> ''
-- [OBSOLETE]       AND VERIFICATION_REF_SHA256 REGEXP '^[a-f0-9]{64}$'
-- [OBSOLETE]       AND VERIFIED_AT IS NOT NULL
-- [OBSOLETE]       AND REVOKED_AT IS NULL
-- [OBSOLETE]     )
-- [OBSOLETE]   ),
-- [OBSOLETE]   CONSTRAINT ck_uc106_binding_revoked CHECK (
-- [OBSOLETE]     STATUS <> 'REVOKED' OR REVOKED_AT IS NOT NULL
-- [OBSOLETE]   )
-- [OBSOLETE] ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;


-- ===== 2026_10_18_uc002_payment_note_command_outbox.sql | source blob d42fd0ab4ad177f47c4afb4883976c47c8c12b20 =====
-- UC-002: dedicated WEB-only non-economic notes and notification intent.
-- ADDITIVE / REVIEW ONLY. NEVER auto-apply from an HTTP endpoint or checkout.
-- Audit WEB.inscripcions ID/column types, privileges and current DDL first.
-- No fiscal ledger, CHARGE, invoice or legacy payment write is part of this migration.
CREATE TABLE IF NOT EXISTS uc002_payment_note_command (
  COMMAND_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ID_INSC INT NOT NULL,
  ACTOR_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACTION VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  INTENT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  BEFORE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  AFTER_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (COMMAND_UUID),
  KEY idx_uc002_note_inscription (ID_INSC, CREATED_AT),
  CONSTRAINT chk_uc002_note_action CHECK (ACTION IN ('SAVE','SAVE_SEND')),
  CONSTRAINT chk_uc002_note_id CHECK (ID_INSC > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revisions cancel superseded HOLD_POLICY intents in the same WEB transaction.
-- Duplicate SAVE_SEND for an unchanged note version records CANCELLED, never
-- a second HOLD. Grant the dedicated note writer UPDATE(STATUS) on this outbox
-- in addition to SELECT/INSERT; never grant DELETE or fiscal table writes.
-- This is a durable HOLD, not an SMTP delivery queue. Recipient/template
-- policy of legacy "enviarNotificacioObsPagament" is NOT approved/resolved.
-- No email or plaintext notes reside here and no generic notice worker
-- must consume these rows. The separate, future UC002 consumer must
-- re-read current WEB state and require explicit policy before any delivery.
CREATE TABLE IF NOT EXISTS uc002_payment_note_outbox (
  COMMAND_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ID_INSC INT NOT NULL,
  NOTES_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  STATUS VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (COMMAND_UUID),
  KEY idx_uc002_note_hold (STATUS, CREATED_AT),
  CONSTRAINT fk_uc002_note_outbox_command FOREIGN KEY (COMMAND_UUID)
    REFERENCES uc002_payment_note_command (COMMAND_UUID)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT chk_uc002_note_hold CHECK (STATUS IN ('HOLD_POLICY','CANCELLED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NOT APPLIED. IF NOT EXISTS does not verify an existing table's columns.
-- The approved migration process must compare INFORMATION_SCHEMA for BOTH
-- tables, collations, PK/FK, grants and InnoDB before allowing this writer.

