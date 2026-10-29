-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql
-- Canonical SHA256: 22ed89076cd33e48ace8e9fb672f4dbc597ad534ac5e53385447cbe5f72eb103
-- Review group: 59_additive_sources

-- UC-090 source-only preparation. DO NOT APPLY without explicit authorization.
-- Durable decision journal. No automatic refund, credit, invoice or notifications.
-- A trusted SIF service must authenticate the payer and lock/reconcile fiscal
-- and payment snapshots before opening or confirming any case.
CREATE TABLE IF NOT EXISTS uc090_late_discount_choice (
    CASE_ID VARCHAR(100) NOT NULL PRIMARY KEY,
    SOURCE_REF VARCHAR(120) NOT NULL,
    PAYER_PARTY_KEY VARCHAR(100) NOT NULL,
    SOURCE_FINGERPRINT CHAR(64) NOT NULL,
    AVAILABLE_SURPLUS_CENTS BIGINT UNSIGNED NOT NULL,
    STATUS VARCHAR(40) NOT NULL,
    CHOICE_OPTION VARCHAR(30) NULL,
    CHOICE_REQUEST_ID VARCHAR(120) NULL,
    CHOICE_ACTOR_ID VARCHAR(100) NULL,
    CHOICE_PAYLOAD_HASH CHAR(64) NULL,
    CHOICE_EVIDENCE_REF VARCHAR(200) NULL,
    CHOICE_EVIDENCE_HASH CHAR(64) NULL,
    CHOICE_AT DATETIME NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- The same adjustment source cannot be claimed by a second payer.
    -- For legitimately independent group recipients, derive separate
    -- source refs from distinct, verified per-payer fiscal obligations.
    UNIQUE KEY uq_uc090_source_ref (SOURCE_REF),
    UNIQUE KEY uq_uc090_choice_request (CHOICE_REQUEST_ID),
    KEY idx_uc090_status (STATUS, CREATED_AT),
    CONSTRAINT chk_uc090_status CHECK (STATUS IN ('AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT')),
    CONSTRAINT chk_uc090_choice CHECK (
        (STATUS='AWAITING_CHOICE' AND CHOICE_OPTION IS NULL AND CHOICE_REQUEST_ID IS NULL
          AND CHOICE_ACTOR_ID IS NULL AND CHOICE_PAYLOAD_HASH IS NULL
          AND CHOICE_EVIDENCE_REF IS NULL AND CHOICE_EVIDENCE_HASH IS NULL AND CHOICE_AT IS NULL)
        OR
        (STATUS='CHOICE_RECORDED_PENDING_SETTLEMENT'
          AND CHOICE_OPTION IN ('REFUND','CREDIT_BALANCE')
          AND CHOICE_REQUEST_ID IS NOT NULL AND CHOICE_ACTOR_ID IS NOT NULL
          AND CHOICE_PAYLOAD_HASH IS NOT NULL
          AND CHOICE_EVIDENCE_REF IS NOT NULL AND CHOICE_EVIDENCE_HASH IS NOT NULL AND CHOICE_AT IS NOT NULL)
    ),
    CONSTRAINT chk_uc090_amount CHECK (AVAILABLE_SURPLUS_CENTS > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
