-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_26_000091_uc090_postpay_coverage.sql
-- Canonical SHA256: 28f0e3e5430fa5cdd6ef714a83153166bd878e4e290e0f9166d8c8f464904172
-- Review group: 59_additive_sources

-- UC-090 preparation only. DO NOT APPLY as part of code review.
-- One immutable SIF evidence graph per commercial approval, with N invoices,
-- payments, movement/provenance and rectification references in canonical JSON.
-- The parent UUID_PAYMENT is only the original CHARGE anchor. This attachment
-- does not allocate the commercial reduction, certify a payer/surplus, execute
-- a fiscal correction or generate financial transactions.
-- Requires 2026_10_26_000090_uc090_postpay_commercial_approval.sql and the
-- canonical enrollment/fund/provenance/rectification schemas. No backfill.
-- Entry points also use enrollment_payment_flow_lock (migration
-- 2026_10_12_000006_create_enrollment_payment_flow_lock.sql); they need INSERT
-- on that coordination table even when only re-reading a frozen attachment.
-- Credit nodes require credit_balance and enrollment_fund_movement.UUID_CREDIT.
CREATE TABLE IF NOT EXISTS uc090_postpayment_coverage (
    APPROVAL_ID VARCHAR(100) NOT NULL PRIMARY KEY,
    APPROVAL_SNAPSHOT_HASH CHAR(64) NOT NULL,
    CONTRACT_VERSION VARCHAR(40) NOT NULL,
    SNAPSHOT_JSON LONGTEXT NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CAPTURED_AT DATETIME(6) NOT NULL,
    CONSTRAINT fk_uc090_coverage_approval FOREIGN KEY (APPROVAL_ID)
        REFERENCES uc090_postpayment_commercial_approval(APPROVAL_ID),
    CONSTRAINT chk_uc090_coverage_version CHECK (CONTRACT_VERSION = 'UC090_SIF_COVERAGE_V1'),
    CONSTRAINT chk_uc090_coverage_json CHECK (JSON_VALID(SNAPSHOT_JSON)),
    CONSTRAINT chk_uc090_coverage_size CHECK (OCTET_LENGTH(SNAPSHOT_JSON) <= 1048576)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
