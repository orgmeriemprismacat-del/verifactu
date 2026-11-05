-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000001_add_debt_claim_case.sql
-- Canonical SHA256: 07768d268f5ce2477b9ed9d3cd61b4f5192ab32ee53677fb32dee153c389878b
-- Review group: 59_additive_sources

-- UC-012. Canonical debt-claim case and idempotent action journal.
-- This is additive: legacy claim screens remain available while they are
-- progressively routed through the SIF case/outbox lifecycle.

CREATE TABLE IF NOT EXISTS debt_claim_case (
    UUID_CASE CHAR(36) NOT NULL PRIMARY KEY,
    OPEN_CASE_KEY VARCHAR(220) NULL UNIQUE,
    SOURCE_TYPE VARCHAR(40) NOT NULL,
    SOURCE_ID VARCHAR(120) NOT NULL,
    UUID_FACTURA CHAR(36) NULL,
    PAYER_TYPE VARCHAR(30) NULL,
    PAYER_KEY_HASH CHAR(64) NULL,
    STATE VARCHAR(30) NOT NULL,
    CURRENT_STAGE VARCHAR(30) NOT NULL,
    POLICY_VERSION VARCHAR(40) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    LAST_NOTICE_AT DATETIME(6) NULL,
    NEXT_ACTION_AT DATETIME(6) NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLES VARCHAR(500) NULL,
    LOCK_VERSION BIGINT NOT NULL DEFAULT 1,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    CLOSED_AT DATETIME(6) NULL,

    KEY idx_debt_claim_source (SOURCE_TYPE, SOURCE_ID, STATE),
    KEY idx_debt_claim_invoice (UUID_FACTURA, STATE),
    KEY idx_debt_claim_next_action (STATE, NEXT_ACTION_AT),
    KEY idx_debt_claim_correlation (CORRELATION_ID),

    CONSTRAINT fk_debt_claim_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),

    CONSTRAINT chk_debt_claim_state CHECK (
        STATE IN ('OPEN', 'PAUSED', 'REVIEW_REQUIRED', 'CLOSED')
    ),
    CONSTRAINT chk_debt_claim_stage CHECK (
        CURRENT_STAGE IN ('FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS debt_claim_event (
    UUID_EVENT CHAR(36) NOT NULL PRIMARY KEY,
    UUID_CASE CHAR(36) NOT NULL,
    IDEMPOTENCY_KEY VARCHAR(180) NOT NULL UNIQUE,
    REQUEST_ID VARCHAR(120) NOT NULL,
    EVENT_TYPE VARCHAR(40) NOT NULL,
    STAGE VARCHAR(30) NOT NULL,
    RESULT VARCHAR(30) NOT NULL,
    PAYLOAD_HASH CHAR(64) NOT NULL,
    PAYLOAD_JSON JSON NOT NULL,
    RESULT_JSON JSON NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLE VARCHAR(100) NULL,
    SOURCE_CHANNEL VARCHAR(30) NOT NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    OCCURRED_AT DATETIME(6) NOT NULL,
    COMPLETED_AT DATETIME(6) NULL,
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    KEY idx_debt_claim_event_case (UUID_CASE, RECORDED_AT),
    KEY idx_debt_claim_event_result (RESULT, RECORDED_AT),
    KEY idx_debt_claim_event_request (REQUEST_ID),
    KEY idx_debt_claim_event_correlation (CORRELATION_ID),

    CONSTRAINT fk_debt_claim_event_case
        FOREIGN KEY (UUID_CASE) REFERENCES debt_claim_case(UUID_CASE),

    CONSTRAINT chk_debt_claim_event_type CHECK (
        EVENT_TYPE IN ('NOTICE', 'PAYMENT_LINK', 'CASE_STATE')
    ),
    CONSTRAINT chk_debt_claim_event_stage CHECK (
        STAGE IN ('FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER')
    ),
    CONSTRAINT chk_debt_claim_event_result CHECK (
        RESULT IN ('REQUESTED', 'APPLIED', 'FAILED', 'REVIEW_REQUIRED')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
