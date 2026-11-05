-- SNAPSHOT-CANDIDATE 2026-10-29. ONLY web_dev corresponding to 2026-10-28 dump.
-- DO NOT EXECUTE without DBA review and four-DB preflight. No schema ledger is invented.
-- Exact canonical web/database/migrations from main 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7.
-- Choose this compiled bundle OR canonical individual files, NEVER both.
-- For existing WEB_DEV data. Not intended for empty or production DB.
USE `web_dev`;

-- ===== 2026_10_14_course_enrollment_pricing_snapshot.sql | source blob 5e3abb9f9aefbbeea66d60768e1b7ab80ce0d9e5 =====
-- UC-014: additive WEB-side commercial price snapshot for new promotional enrollments.
-- Preconditions: backup; check DB name/env; review InnoDB conversion of existing
-- inscripcions/promocions before enabling one-use codes. NO historic backfill.
CREATE TABLE IF NOT EXISTS course_enrollment_pricing_snapshot (
  ID_INSC INT NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_KIND VARCHAR(20) NOT NULL,
  DISCOUNT_CODE VARCHAR(25) NOT NULL,
  DISCOUNT_MODE VARCHAR(16) NOT NULL,
  DISCOUNT_PCT INT DEFAULT NULL,
  PROMOTION_REF_ID INT DEFAULT NULL,
  CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID_INSC),
  KEY idx_course_pricing_idpag (IDPAG),
  CONSTRAINT chk_course_pricing_exact_net
    CHECK (BASE_AMOUNT >= DISCOUNT_AMOUNT AND DISCOUNT_AMOUNT >= 0
      AND NET_AMOUNT = BASE_AMOUNT - DISCOUNT_AMOUNT),
  CONSTRAINT chk_course_pricing_kind
    CHECK (DISCOUNT_KIND IN ('UNIQUE', 'MEETING')),
  CONSTRAINT chk_course_pricing_mode
    CHECK (DISCOUNT_MODE IN ('PERCENT', 'AMOUNT', 'FIXED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Read-only post-migration checks:
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('inscripcions', 'promocions', 'course_enrollment_pricing_snapshot');


-- ===== 2026_10_14_group_enrollment_idempotency.sql | source blob 66b43d2aafdd457adf0dbaa334b6e468105b9033 =====
-- UC-015 GRUP: una fila per intent d'alta CONFIRMAT, amb unicitat per clau.
-- PRECONDICIO: migrar a BD WEB de cada entorn abans d'activar el codi.
-- Aquest registre es crea DINS la mateixa transaccio que respGrups/inscripcions.
-- Cap fila no queda registrada si la transaccio d'alta fa ROLLBACK.
-- No executar al hosting sense revisar motors, backup i tall coordinat.
CREATE TABLE IF NOT EXISTS group_enrollment_attempts (
  REQUEST_KEY CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PAYLOAD_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  RETURN_TOKEN VARCHAR(512) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COMMITTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  -- PENDING = crash possible després del COMMIT; mai reenviar cegament.
  -- SMTP_ACCEPTED = tots els send() han retornat true (no confirma recepcio).
  -- REVIEW_REQUIRED = hi ha hagut error/error de transport parcial.
  NOTIFICATION_STATUS ENUM('PENDING', 'SMTP_ACCEPTED', 'REVIEW_REQUIRED') NOT NULL DEFAULT 'PENDING',
  NOTIFICATION_CHECKED_AT DATETIME(6) NULL,
  PRIMARY KEY (REQUEST_KEY),
  UNIQUE KEY uq_group_enrollment_idpag (IDPAG)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Post-migracio: verificar que existeix i que el motor és InnoDB.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME = 'group_enrollment_attempts';


-- ===== 2026_10_16_000044_add_fact_relation_maintenance_history.sql | source blob 84a29c2bff71de96c26fb13acc94fa1fdbfaeb8f =====
-- UC-044 WEB side. Additive history; no backfill or change to existing mappings.
-- Execute only on the approved matching WEB database after explicit authorization.
CREATE TABLE fact_relation_maintenance_event (
    UUID_ITEM CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    UUID_RUN CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INPUT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLE VARCHAR(80) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    BEFORE_JSON JSON NOT NULL,
    AFTER_JSON JSON NOT NULL,
    RESULT_JSON JSON NOT NULL,
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_uc044_web_invoice (UUID_FACTURA,RECORDED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER uc044_history_no_update BEFORE UPDATE ON fact_relation_maintenance_event
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC044_HISTORY_IMMUTABLE';
CREATE TRIGGER uc044_history_no_delete BEFORE DELETE ON fact_relation_maintenance_event
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC044_HISTORY_IMMUTABLE';

-- Dedicated maintenance account: SELECT on inscripcions and fact_rels;
-- UPDATE (FACTURA_RELACIONADA,SYNC_STATE) on fact_rels;
-- SELECT/INSERT only on fact_relation_maintenance_event. No DELETE, no UPDATE
-- UUID/document type/idempotency key, no enrollment/payment writes.


-- ===== 2026_10_16_000047_add_sif_summary_state.sql | source blob d6829e0d40061e2099f32c4a3916f30fa8f7fbea =====
-- WEB-only operational projection. No cross-server FK, fiscal mutation or backfill.
CREATE TABLE IF NOT EXISTS sif_legacy_summary_state (
    UUID_FACTURA CHAR(36) NOT NULL,
    SOURCE_TYPE VARCHAR(20) NOT NULL,
    SOURCE_ID BIGINT NOT NULL,
    VERSION_NO BIGINT NOT NULL,
    NUM_VISIBLE VARCHAR(120) NOT NULL,
    ESTAT_COBRAMENT VARCHAR(30) NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    PROJECTION_KEY CHAR(64) NOT NULL,
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID),
    KEY idx_sif_summary_source (SOURCE_TYPE, SOURCE_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sif_legacy_summary_history (
    UUID_FACTURA CHAR(36) NOT NULL,
    SOURCE_TYPE VARCHAR(20) NOT NULL,
    SOURCE_ID BIGINT NOT NULL,
    VERSION_NO BIGINT NOT NULL,
    NUM_VISIBLE VARCHAR(120) NOT NULL,
    ESTAT_COBRAMENT VARCHAR(30) NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    PROJECTION_KEY CHAR(64) NOT NULL,
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO),
    -- The WEB reader checks history by source when the current row is absent.
    KEY idx_sif_summary_history_source (SOURCE_TYPE, SOURCE_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_16_course_enrollment_attempt_journal.sql | source blob a53bf150e8b919aa6ee4aea34304a9aa721260cb =====
-- Prepared only. Apply separately to the selected WEB schema after review.
-- Operational recovery metadata; no fiscal writes, PII payloads or email tokens.
CREATE TABLE IF NOT EXISTS course_enrollment_attempt_journal (
    ATTEMPT_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACADEMIC_LOCK_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATE VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ID_INSC BIGINT UNSIGNED NULL,
    IDPAG BIGINT UNSIGNED NULL,
    ERROR_KIND VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NULL,
    CREATED_AT DATETIME NOT NULL,
    UPDATED_AT DATETIME NOT NULL,
    PRIMARY KEY (ATTEMPT_ID),
    KEY idx_course_attempt_academic (ACADEMIC_LOCK_KEY, CREATED_AT),
    KEY idx_course_attempt_review (STATE, CREATED_AT),
    CONSTRAINT chk_course_attempt_state CHECK (STATE IN ('STARTED','PERSISTED','REVIEW_REQUIRED')),
    CONSTRAINT chk_course_attempt_identity CHECK (
        (IDPAG IS NULL OR IDPAG > 0)
        AND (ID_INSC IS NULL OR (ID_INSC > 0 AND IDPAG IS NOT NULL))
    ),
    CONSTRAINT chk_course_attempt_persisted CHECK (STATE <> 'PERSISTED' OR ID_INSC IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_16_course_enrollment_temporal_snapshot.sql | source blob 1e0ce92989ea027ea77a4f159c50121164cd029e =====
-- UC-020c. Additive WEB-only schema, NOT run by this commit.
-- Prerequisites: verify DATABASE() is the intended web_dev/web_pre database;
-- approved backup and deployment window; inspect engines for descomptes,
-- preu and inscripcions. Do not write to SIF, original or legacy GESTIO.
-- Separate from UNIQUE/MEETING so existing snapshot constraints and old
-- legitimate promotions are neither rewritten nor reclassified.
-- PRECHECK REQUIRED before activation (not executed by this migration):
-- WEB session isolation must be REPEATABLE-READ; 'descomptes' must retain
-- idx_desc_price_window(ID_PREU,DATAI,DATAF) as versioned in the greenfield
-- WEB schema. Without that indexed locking range, UC-020c deliberately
-- fails closed before IDPAG rather than risking a catalogue phantom.
CREATE TABLE IF NOT EXISTS course_enrollment_temporal_snapshot (
  ID_INSC INT NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  ID_PREU INT NOT NULL,
  TIPUS INT NOT NULL,
  DESCOMPTE_ID INT NOT NULL,
  CURS_SCOPE VARCHAR(100) NOT NULL,
  MES_SCOPE VARCHAR(32) NOT NULL,
  -- The actual course/edition/hours at enrollment time, NOT later curs rows.
  ENROLLMENT_COURSE_CODE VARCHAR(10) NOT NULL,
  ENROLLMENT_HOURS VARCHAR(32) NOT NULL,
  ENROLLMENT_EDITION VARCHAR(16) NOT NULL,
  RULE_VALID_FROM_EPOCH BIGINT UNSIGNED NOT NULL,
  RULE_VALID_TO_EPOCH BIGINT UNSIGNED DEFAULT NULL,
  RULE_EVALUATED_AT_EPOCH BIGINT UNSIGNED NOT NULL,
  PERCENTATGE INT NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  RULE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID_INSC),
  KEY idx_course_temporal_idpag (IDPAG),
  CONSTRAINT chk_course_temporal_type CHECK (TIPUS BETWEEN 11 AND 99),
  CONSTRAINT chk_course_temporal_percent CHECK (PERCENTATGE BETWEEN 1 AND 99),
  CONSTRAINT chk_course_temporal_money CHECK (
      BASE_AMOUNT > 0 AND DISCOUNT_AMOUNT > 0 AND NET_AMOUNT > 0
      AND NET_AMOUNT = BASE_AMOUNT - DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_course_temporal_window CHECK (
      RULE_VALID_TO_EPOCH IS NULL OR RULE_VALID_TO_EPOCH >= RULE_VALID_FROM_EPOCH
  ),
  CONSTRAINT chk_course_temporal_evaluation CHECK (
      RULE_EVALUATED_AT_EPOCH >= RULE_VALID_FROM_EPOCH AND
      (RULE_VALID_TO_EPOCH IS NULL OR
       RULE_EVALUATED_AT_EPOCH <= RULE_VALID_TO_EPOCH)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Post-migration, READ ONLY. No activation is implied:
SELECT DATABASE() AS inspected_web_database;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('preu', 'descomptes', 'inscripcions',
                   'course_enrollment_temporal_snapshot');


-- ===== 2026_10_16_uc020b_projection_receipt.sql | source blob 20867aec4881d96092ff562e5a9655aaafd260f5 =====
-- UC-020b: WEB-side durable CAS receipt. PREPARED ONLY, NOT APPLIED.
-- The SIF PRICE_PROJECTION and UC116 REVIEW live in a SEPARATE database.
-- Applying this DDL alone DOES NOT authorize the writer or payment cutover.
-- One immutable receipt per enrollment; a later price revision needs its own
-- explicit, authorized versioning flow, not a replacement of this receipt.
-- No personal cause, filename, evidence bytes, DNI, email, bearer or URLs.
CREATE TABLE IF NOT EXISTS uc020b_web_projection_receipt (
    ID_INSC BIGINT NOT NULL,
    UUID_VALIDATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UUID_OPERATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUEST_ID VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    DECISION_CODE VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PROPOSAL_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CONFIRMATION_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    QUOTE_REVISION VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    OLD_NET DECIMAL(12,2) NOT NULL,
    NEW_NET DECIMAL(12,2) NOT NULL,
    VALID_DESC TINYINT UNSIGNED NOT NULL,
    TIPUS_DESC TINYINT UNSIGNED NOT NULL,
    RECORDED_AT_UTC DATETIME NOT NULL,
    RECEIPT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (ID_INSC),
    UNIQUE KEY uq_uc020b_validation (UUID_VALIDATION),
    UNIQUE KEY uq_uc020b_request (REQUEST_ID),
    UNIQUE KEY uq_uc020b_receipt (RECEIPT_SHA256),
    KEY idx_uc020b_operation (UUID_OPERATION, RECORDED_AT_UTC),
    CONSTRAINT chk_uc020b_receipt_amount CHECK (OLD_NET > 0 AND NEW_NET > 0),
    CONSTRAINT chk_uc020b_receipt_decision CHECK (
        (DECISION_CODE = 'APPROVED' AND VALID_DESC = 1 AND TIPUS_DESC IN (5,6,7,8)) OR
        (DECISION_CODE = 'REJECTED' AND VALID_DESC = 2 AND TIPUS_DESC IN (0,1))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_16_uc107_confirmation_reissue_audit.sql | source blob aa02b5dbd1119a710c31ac20ffc48252ff005b49 =====
-- UC-107 / 16 Oct 2026. ADDITIVE PREPARED DDL; NOT EXECUTED.
-- WEB selected schema only. No USE, fiscal mutation, bearer, DNI or email.
-- A unique signed request hash defeats backend replay for BOTH channels.
CREATE TABLE IF NOT EXISTS uc107_confirmation_reissue_audit (
  AUDIT_ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CHANNEL VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ENROLLMENT_ID BIGINT UNSIGNED NOT NULL,
  ACTOR_ID VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  VERIFICATION_REF VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  TOKEN_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL,
  PRIMARY KEY (AUDIT_ID),
  UNIQUE KEY uc107_reissue_request (REQUEST_HASH),
  KEY uc107_reissue_enrollment_time (ENROLLMENT_ID, CREATED_AT),
  KEY uc107_reissue_actor_time (ACTOR_ID, CREATED_AT),
  CONSTRAINT chk_uc107_reissue_channel CHECK (CHANNEL IN ('PORTAL','SECRETARIA')),
  CONSTRAINT chk_uc107_reissue_enrollment CHECK (ENROLLMENT_ID > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 2026_10_16_uc107_enrollment_receipt.sql | source blob 052a52b0941534f9213c54b493cd7329a8e99c9f =====
-- UC-107. ADDITIVE ONLY. Prepared, NOT executed by the audit.
-- Apply to the selected WEB schema through the approved migration process.
-- No USE, no legacy/fiscal data changes, no automatic expiry of enrollment.
CREATE TABLE IF NOT EXISTS uc107_enrollment_receipt (
  REQUEST_HASH char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACADEMIC_KEY varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PAYLOAD_HASH char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CHANNEL varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  STATUS varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  IDPAG bigint unsigned DEFAULT NULL,
  ID_INSC bigint unsigned DEFAULT NULL,
  RETURN_TOKEN text CHARACTER SET ascii COLLATE ascii_bin,
  RESOLUTION_JSON json DEFAULT NULL,
  CREATED_AT datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UPDATED_AT datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (REQUEST_HASH),
  KEY uc107_academic_status (ACADEMIC_KEY, STATUS),
  KEY uc107_idpag (IDPAG),
  CONSTRAINT uc107_attempt_status CHECK (STATUS IN ('STARTED','ID_RESERVED','COMMITTED','RECONCILED_ABORTED'))
) ENGINE=InnoDB;

