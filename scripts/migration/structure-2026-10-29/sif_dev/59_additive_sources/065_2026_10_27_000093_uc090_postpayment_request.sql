-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000093_uc090_postpayment_request.sql
-- Canonical SHA256: 6f8f9995ce4983f1a02120a4691cc450370fddebd3a2d25addadefc9944e66c5
-- Review group: 59_additive_sources

-- UC090 development candidate, NOT APPLIED. Requires manual approval before rollout.
-- Authenticated Secretariat request intake AFTER an already confirmed CHARGE.
-- This does not approve discounts, issue/rectify invoices, refund or create credit.
-- Append-only pending claim with immutable SIF source snapshot and safe retries.
-- Provision grants narrowly; endpoint is disabled unless explicitly enabled.
CREATE TABLE IF NOT EXISTS uc090_postpayment_request (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    SOURCE_REF VARCHAR(120) NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    REQUESTED_DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    CREATED_BY VARCHAR(100) NOT NULL,
    SOURCE_HASH CHAR(64) NOT NULL,
    REQUEST_HASH CHAR(64) NOT NULL,
    SOURCE_SNAPSHOT_JSON LONGTEXT NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'PENDING_COMMERCIAL_REVIEW',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc090_request_source (SOURCE_REF),
    -- Never open another application of the same discount for a later fraction.
    UNIQUE KEY uq_uc090_request_enrollment_type (ID_INSC, REQUESTED_DISCOUNT_TYPE),
    KEY idx_uc090_request_enrollment (ID_INSC, CREATED_AT),
    KEY idx_uc090_request_payment (UUID_PAYMENT),
    CONSTRAINT fk_uc090_request_payment FOREIGN KEY (UUID_PAYMENT)
        REFERENCES payment_transaction(UUID_PAYMENT),
    CONSTRAINT chk_uc090_request_type CHECK (REQUESTED_DISCOUNT_TYPE BETWEEN 1 AND 99),
    CONSTRAINT chk_uc090_request_pending CHECK (STATUS='PENDING_COMMERCIAL_REVIEW'),
    CONSTRAINT chk_uc090_request_snapshot_json CHECK (JSON_VALID(SOURCE_SNAPSHOT_JSON)),
    CONSTRAINT chk_uc090_request_snapshot_bytes CHECK (OCTET_LENGTH(SOURCE_SNAPSHOT_JSON) <= 65535)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
