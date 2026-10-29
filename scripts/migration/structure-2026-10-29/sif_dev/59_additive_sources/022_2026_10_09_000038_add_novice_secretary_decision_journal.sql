-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql
-- Canonical SHA256: 46b03ea3a1b52dfce93a0f36d3aff058bf1e7a604d550093dfbba8badd802ae1
-- Review group: 59_additive_sources

-- UC-111 A111-03. Durable intent and reconciliation checkpoint only.
-- NEVER assume a transaction covering SIF and legacy databases.
-- Inert unless a reviewed internal coordinator invokes the repository.
-- No emails, secret tokens, NIF/DNI, email addresses or document bodies stored.

CREATE TABLE IF NOT EXISTS novice_secretary_decision_journal (
    UUID_JOURNAL CHAR(36) NOT NULL PRIMARY KEY,
    REQUEST_ID VARCHAR(120) NOT NULL,
    UUID_OPERATION CHAR(36) NOT NULL,
    ID_INSC BIGINT NOT NULL,
    DESIRED_VALIDAT TINYINT NOT NULL,
    ACTOR_ID VARCHAR(100) NOT NULL,
    REQUEST_FINGERPRINT CHAR(64) NOT NULL,
    STATE VARCHAR(30) NOT NULL DEFAULT 'REQUESTED',
    LEGACY_OBSERVED_VALIDAT TINYINT NULL,
    SIF_OBSERVED_DECISION VARCHAR(20) NULL,
    STUDENT_UUID_NOTIFICATION CHAR(36) NULL,
    SECRETARY_UUID_NOTIFICATION CHAR(36) NULL,
    REVIEW_REASON VARCHAR(120) NULL,
    REQUESTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    LEGACY_CONFIRMED_AT DATETIME(6) NULL,
    SIF_CONFIRMED_AT DATETIME(6) NULL,
    OUTBOX_CONFIRMED_AT DATETIME(6) NULL,
    LAST_CHECKED_AT DATETIME(6) NULL,
    UNIQUE KEY uq_uc111_decision_request (REQUEST_ID),
    UNIQUE KEY uq_uc111_decision_enrollment (ID_INSC),
    UNIQUE KEY uq_uc111_decision_operation (UUID_OPERATION),
    KEY idx_uc111_decision_state (STATE, REQUESTED_AT),
    CONSTRAINT fk_uc111_decision_operation
        FOREIGN KEY (UUID_OPERATION) REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT chk_uc111_decision_desired
        CHECK (DESIRED_VALIDAT IN (1, 2)),
    CONSTRAINT chk_uc111_decision_state
        CHECK (STATE IN ('REQUESTED', 'LEGACY_COMMITTED', 'SIF_PROJECTED',
                        'OUTBOX_QUEUED', 'REVIEW_REQUIRED')),
    CONSTRAINT chk_uc111_decision_legacy
        CHECK (LEGACY_OBSERVED_VALIDAT IS NULL OR LEGACY_OBSERVED_VALIDAT IN (1, 2)),
    CONSTRAINT chk_uc111_decision_sif
        CHECK (SIF_OBSERVED_DECISION IS NULL OR SIF_OBSERVED_DECISION IN ('VALIDATED', 'REJECTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
