-- SIF_DEV bootstrap part 05 / canonical migrations 41-50. GENERATED.

-- BEGIN 2026_10_02_000032_add_usoc_lifecycle_execution.sql sha256=62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c
CREATE TABLE IF NOT EXISTS usoc_lifecycle_execution (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_EXECUTION CHAR(36) NOT NULL UNIQUE,
    REQUEST_ID VARCHAR(120) NOT NULL UNIQUE,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    OPERATION VARCHAR(30) NOT NULL,
    STATE VARCHAR(30) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLES VARCHAR(255) NULL,
    REQUEST_HASH CHAR(64) NOT NULL,
    REQUEST_JSON JSON NOT NULL,
    PLAN_HASH CHAR(64) NOT NULL,
    PLAN_JSON JSON NOT NULL,
    RESULT_JSON JSON NULL,
    REVIEW_REASON VARCHAR(255) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    COMPLETED_AT DATETIME(6) NULL,
    KEY idx_usoc_lifecycle_case (ID_INSC, IDPAG, CREATED_AT),
    KEY idx_usoc_lifecycle_state (STATE, CREATED_AT),
    CONSTRAINT chk_usoc_lifecycle_operation
        CHECK (OPERATION IN ('CANCELLATION')),
    CONSTRAINT chk_usoc_lifecycle_state
        CHECK (STATE IN ('REQUESTED', 'COMPLETED', 'REVIEW_REQUIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_02_000032_add_usoc_lifecycle_execution.sql','62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c');
-- END 2026_10_02_000032_add_usoc_lifecycle_execution.sql

-- BEGIN 2026_10_03_000001_add_uc010_version_governance.sql sha256=0abb9ed5a09da3e989d015fa010b5ba17a80f96df0c3a572356189bd94be4cec
-- UC-010 · Governança de configuració i versió.
-- Migració additiva: no modifica cap migració ja aplicada.
--
-- Objectius:
--  * idempotència de l'alta de candidata i declaració;
--  * una única referència serialitzable a la versió activa;
--  * journal immutable d'activacions amb evidència del runtime observat.

ALTER TABLE sif_version
    ADD COLUMN IDEMPOTENCY_KEY VARCHAR(140) NULL,
    ADD COLUMN IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NULL,
    ADD UNIQUE KEY uq_sif_version_idempotency (IDEMPOTENCY_KEY);

ALTER TABLE sif_declaration
    ADD COLUMN IDEMPOTENCY_KEY VARCHAR(140) NULL,
    ADD COLUMN IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NULL,
    ADD UNIQUE KEY uq_sif_declaration_idempotency (IDEMPOTENCY_KEY);

CREATE TABLE IF NOT EXISTS sif_version_state (
    ID TINYINT NOT NULL PRIMARY KEY,
    ACTIVE_UUID_VERSION CHAR(36) NULL,
    LOCK_VERSION BIGINT NOT NULL DEFAULT 0,
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_sif_version_state_active
        FOREIGN KEY (ACTIVE_UUID_VERSION) REFERENCES sif_version(UUID_VERSION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO sif_version_state (ID, ACTIVE_UUID_VERSION, LOCK_VERSION)
VALUES (1, NULL, 0);

CREATE TABLE IF NOT EXISTS sif_version_activation (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_ACTIVATION CHAR(36) NOT NULL UNIQUE,
    IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE,
    IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NOT NULL,
    UUID_VERSION CHAR(36) NOT NULL,
    PREVIOUS_UUID_VERSION CHAR(36) NULL,
    UUID_DECLARATION CHAR(36) NOT NULL,
    UUID_BACKUP_EVIDENCE CHAR(36) NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLE VARCHAR(80) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    ENVIRONMENT VARCHAR(30) NOT NULL,
    RUNTIME_GIT_REVISION CHAR(40) NOT NULL,
    RUNTIME_ARTIFACT_HASH CHAR(64) NOT NULL,
    RUNTIME_CONFIG_HASH CHAR(64) NOT NULL,
    RUNTIME_DATABASE_VERSION VARCHAR(80) NOT NULL,
    RUNTIME_EVIDENCE_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'ACTIVATED',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_sif_version_activation_version (UUID_VERSION, CREATED_AT),
    KEY idx_sif_version_activation_correlation (CORRELATION_ID, CREATED_AT),
    CONSTRAINT fk_sif_version_activation_version
        FOREIGN KEY (UUID_VERSION) REFERENCES sif_version(UUID_VERSION),
    CONSTRAINT fk_sif_version_activation_previous
        FOREIGN KEY (PREVIOUS_UUID_VERSION) REFERENCES sif_version(UUID_VERSION),
    CONSTRAINT fk_sif_version_activation_declaration
        FOREIGN KEY (UUID_DECLARATION) REFERENCES sif_declaration(UUID_DECLARATION),
    CONSTRAINT fk_sif_version_activation_backup
        FOREIGN KEY (UUID_BACKUP_EVIDENCE) REFERENCES backup_restore_evidence(UUID_EVIDENCE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_03_000001_add_uc010_version_governance.sql','0abb9ed5a09da3e989d015fa010b5ba17a80f96df0c3a572356189bd94be4cec');
-- END 2026_10_03_000001_add_uc010_version_governance.sql

-- BEGIN 2026_10_03_000033_add_credit_balance_idempotency.sql sha256=d879834162350b6812f582aae7a2aedc6f2a75328bf534f64ef6a04c0bfcb651
-- UC-006 / UC-029: optional caller-provided idempotency for generic credit balances.
-- Existing balances remain valid with NULL idempotency fields. New callers that
-- supply a key get payload-equivalence protection without guessing business
-- identity from SOURCE_TYPE/SOURCE_ID.

ALTER TABLE credit_balance
    ADD COLUMN IDEMPOTENCY_KEY VARCHAR(160) NULL AFTER UUID_CREDIT,
    ADD COLUMN IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NULL AFTER IDEMPOTENCY_KEY,
    ADD UNIQUE KEY uq_credit_balance_idempotency (IDEMPOTENCY_KEY),
    ADD CONSTRAINT chk_credit_balance_idempotency_pair CHECK (
        (IDEMPOTENCY_KEY IS NULL AND IDEMPOTENCY_PAYLOAD_HASH IS NULL)
        OR
        (IDEMPOTENCY_KEY IS NOT NULL AND IDEMPOTENCY_PAYLOAD_HASH IS NOT NULL)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_03_000033_add_credit_balance_idempotency.sql','d879834162350b6812f582aae7a2aedc6f2a75328bf534f64ef6a04c0bfcb651');
-- END 2026_10_03_000033_add_credit_balance_idempotency.sql

-- BEGIN 2026_10_04_000001_harden_uc010_version_governance.sql sha256=600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92
-- UC-010 · Hardening de persistència per governança de versió.
-- Migració additiva: no modifica 2026_10_03_000001_add_uc010_version_governance.sql.
--
-- Garanties:
--  * com a màxim una fila sif_version amb STATUS='ACTIVE', fins i tot amb SQL directe;
--  * estats UC-010 de sif_version i journal limitats al contracte documentat;
--  * sif_version_activation és append-only també a nivell de base de dades.

ALTER TABLE sif_version
    ADD COLUMN ACTIVE_UNIQUE_GUARD TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN STATUS = 'ACTIVE' THEN 1 ELSE NULL END
        ) STORED,
    ADD UNIQUE KEY uq_sif_version_single_active (ACTIVE_UNIQUE_GUARD),
    ADD CONSTRAINT chk_sif_version_status_uc010
        CHECK (STATUS IN ('DRAFT', 'ACTIVE', 'SUPERSEDED'));

ALTER TABLE sif_version_activation
    ADD CONSTRAINT chk_sif_version_activation_status_uc010
        CHECK (STATUS = 'ACTIVATED');

DROP TRIGGER IF EXISTS trg_sif_version_activation_no_update;
CREATE TRIGGER trg_sif_version_activation_no_update
BEFORE UPDATE ON sif_version_activation
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_version_activation is immutable';

DROP TRIGGER IF EXISTS trg_sif_version_activation_no_delete;
CREATE TRIGGER trg_sif_version_activation_no_delete
BEFORE DELETE ON sif_version_activation
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_version_activation is immutable';

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000001_harden_uc010_version_governance.sql','600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92');
-- END 2026_10_04_000001_harden_uc010_version_governance.sql

-- BEGIN 2026_10_04_000002_harden_uc010_singleton_state.sql sha256=704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a
-- UC-010 · Hardening addicional del singleton d'activació.
-- Migració additiva: conserva les migracions UC-010 anteriors.
--
-- Objectius:
--  * migrar de manera segura una ACTIVE preexistent al pointer singleton;
--  * impedir files singleton amb ID diferent d'1;
--  * impedir DELETE directe del pointer de governança.

UPDATE sif_version_state AS state_row
JOIN (
    SELECT MIN(UUID_VERSION) AS UUID_VERSION, COUNT(*) AS ACTIVE_COUNT
    FROM sif_version
    WHERE STATUS = 'ACTIVE'
) AS active_state
    ON active_state.ACTIVE_COUNT = 1
SET state_row.ACTIVE_UUID_VERSION = active_state.UUID_VERSION
WHERE state_row.ID = 1
  AND state_row.ACTIVE_UUID_VERSION IS NULL;

ALTER TABLE sif_version_state
    ADD CONSTRAINT chk_sif_version_state_singleton_uc010
        CHECK (ID = 1);

DROP TRIGGER IF EXISTS trg_sif_version_state_no_delete;
CREATE TRIGGER trg_sif_version_state_no_delete
BEFORE DELETE ON sif_version_state
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_version_state singleton cannot be deleted';

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000002_harden_uc010_singleton_state.sql','704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a');
-- END 2026_10_04_000002_harden_uc010_singleton_state.sql

-- BEGIN 2026_10_04_000033_add_aeat_attempt_evidence_id.sql sha256=d0dc1e46137214f907f60a99378c834503fb317672fbb431904635ef15dd3014
-- UC-009: structured link between a local submission attempt and its private AEAT evidence bundle.
-- Existing attempts remain NULL; no heuristic backfill is performed.
ALTER TABLE aeat_submission_attempt
    ADD COLUMN EVIDENCE_ID VARCHAR(64) NULL AFTER REQUEST_HASH,
    ADD UNIQUE KEY uq_aeat_attempt_evidence (EVIDENCE_ID);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000033_add_aeat_attempt_evidence_id.sql','d0dc1e46137214f907f60a99378c834503fb317672fbb431904635ef15dd3014');
-- END 2026_10_04_000033_add_aeat_attempt_evidence_id.sql

-- BEGIN 2026_10_04_000033_add_payment_external_receipt_claim.sql sha256=2899a022ffd4eeebc878e368ebe6a215ffcd2be96a703947d5d8b89bf4acce85
-- UC-023: cross-channel claim for one real external receipt.
--
-- The payment IDENTITY key is channel/use-case specific; this table provides
-- a second, global uniqueness boundary for the external economic fact.
-- Historical rows are not auto-backfilled because duplicate legacy bank
-- references require explicit reconciliation. New writes claim the receipt
-- atomically and a historical receipt is claimed when it is first reconciled.

CREATE TABLE IF NOT EXISTS payment_external_receipt_claim (
    RECEIPT_KEY VARCHAR(180) PRIMARY KEY,
    RECEIPT_TYPE VARCHAR(30) NOT NULL,
    RECEIPT_VALUE VARCHAR(120) NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_external_receipt_type_value (RECEIPT_TYPE, RECEIPT_VALUE),
    KEY idx_payment_external_receipt_payment (UUID_PAYMENT),
    CONSTRAINT fk_payment_external_receipt_payment
        FOREIGN KEY (UUID_PAYMENT) REFERENCES payment_transaction(UUID_PAYMENT)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000033_add_payment_external_receipt_claim.sql','2899a022ffd4eeebc878e368ebe6a215ffcd2be96a703947d5d8b89bf4acce85');
-- END 2026_10_04_000033_add_payment_external_receipt_claim.sql

-- BEGIN 2026_10_04_000034_anchor_aeat_evidence_response.sql sha256=82556a5e5683ed71872031dc0751de80d0847bf4a7896a4b7f7a3b393063e940
-- UC-009: DB anchor for the protected AEAT response bundle.
-- Automatic evidence reconciliation requires these values to match the verified private files.
ALTER TABLE aeat_submission_attempt
    ADD COLUMN EVIDENCE_RESPONSE_SHA256 CHAR(64) NULL AFTER EVIDENCE_ID,
    ADD COLUMN EVIDENCE_HTTP_STATUS INT NULL AFTER EVIDENCE_RESPONSE_SHA256;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000034_anchor_aeat_evidence_response.sql','82556a5e5683ed71872031dc0751de80d0847bf4a7896a4b7f7a3b393063e940');
-- END 2026_10_04_000034_anchor_aeat_evidence_response.sql

-- BEGIN 2026_10_04_000034_extend_enrollment_fund_exits.sql sha256=32b3a8e214004227dee3c611183d8f2f4d0bc74c982fc9858680b629859eb41f
-- UC-006 / UC-028 / UC-029.
-- Extend the enrollment fund ledger so a paid amount attributed to an
-- enrollment can leave that enrollment exactly once either as a confirmed
-- REFUND or as a credit balance. This does not create a second bank movement:
-- REFUND_EXIT references the real REFUND payment; CREDIT_CREATE references
-- the internal credit_balance row.

ALTER TABLE enrollment_fund_movement
    ADD COLUMN UUID_CREDIT CHAR(36) NULL AFTER UUID_PAYMENT,
    ADD KEY idx_enrollment_fund_credit (UUID_CREDIT),
    ADD CONSTRAINT fk_enrollment_fund_credit
        FOREIGN KEY (UUID_CREDIT) REFERENCES credit_balance(UUID_CREDIT);

ALTER TABLE enrollment_fund_movement
    DROP CHECK chk_enrollment_fund_type,
    DROP CHECK chk_enrollment_fund_parties,
    ADD CONSTRAINT chk_enrollment_fund_type CHECK (
        MOVEMENT_TYPE IN (
            'EXTERNAL_ALLOCATION',
            'INTERNAL_TRANSFER',
            'REVERSAL',
            'COMPENSATION_ALLOCATION',
            'REFUND_EXIT',
            'CREDIT_CREATE'
        )
    ),
    ADD CONSTRAINT chk_enrollment_fund_parties CHECK (
        (MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND (
                UUID_CREDIT IS NULL
                OR (
                    UUID_CREDIT IS NOT NULL
                    AND UUID_FACTURA IS NOT NULL
                    AND ID_FACTURA_LINIA IS NOT NULL
                )
            ))
        OR
        (MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND ID_INSC_ORIGEN <> ID_INSC_DESTI
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'REFUND_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'CREDIT_CREATE'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_CREDIT IS NOT NULL)
        OR
        (MOVEMENT_TYPE = 'REVERSAL'
            AND REVERSES_UUID_MOVEMENT IS NOT NULL)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000034_extend_enrollment_fund_exits.sql','32b3a8e214004227dee3c611183d8f2f4d0bc74c982fc9858680b629859eb41f');
-- END 2026_10_04_000034_extend_enrollment_fund_exits.sql

-- BEGIN 2026_10_04_000034_prepare_course_change_event_legacy.sql sha256=90404886d132e8a17e24cf7f9be08eb6520c19f723f23caa91d88499c9d90eb1
-- UC-006 / UC-071 migration-order repair.
-- 2026_09_15_000003 created a legacy table named course_change_event with
-- UUID_CHANGE. The canonical 2026_10_04_000035 migration needs the same name
-- for the new UUID_EVENT orchestration aggregate. This additive migration is
-- intentionally named 000034_* so MigrationRunner executes it before 000035,
-- without changing the SHA of any already-applied migration.

SET @cc_table_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event'
);

SET @cc_has_uuid_change := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event'
      AND COLUMN_NAME = 'UUID_CHANGE'
);

SET @cc_has_uuid_event := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event'
      AND COLUMN_NAME = 'UUID_EVENT'
);

SET @cc_legacy_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'course_change_event_legacy_20260915'
);

SET @cc_prepare_sql := CASE
    WHEN @cc_table_exists = 1
      AND @cc_has_uuid_change = 1
      AND @cc_has_uuid_event = 0
      AND @cc_legacy_exists = 0
    THEN 'RENAME TABLE course_change_event TO course_change_event_legacy_20260915'
    ELSE 'SELECT 1'
END;

PREPARE cc_prepare_stmt FROM @cc_prepare_sql;
EXECUTE cc_prepare_stmt;
DEALLOCATE PREPARE cc_prepare_stmt;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000034_prepare_course_change_event_legacy.sql','90404886d132e8a17e24cf7f9be08eb6520c19f723f23caa91d88499c9d90eb1');
-- END 2026_10_04_000034_prepare_course_change_event_legacy.sql
