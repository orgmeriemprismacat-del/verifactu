-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000108_uc090_family_payer_allocation.sql
-- Canonical SHA256: 2ba27d0ab1fbb64b230dbadc38500d9e74a52f903e67b91f9904834ad27dfe77
-- Review group: 59_additive_sources

-- UC090 exact original-payer cash lot allocation, PREPARED ONLY.
-- This table is NOT a refund/credit order and NOT customer consent.
-- It freezes one human-reviewed allocation candidate after all UC005 F1s.
CREATE TABLE IF NOT EXISTS uc090_family_payer_allocation (
    REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    APPROVAL_ID VARCHAR(100) NOT NULL,
    ID_INSC INT UNSIGNED NOT NULL,
    FISCAL_PLAN_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SOURCE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ALLOCATION_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ALLOCATION_JSON LONGTEXT NOT NULL,
    CUSTODY_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REVIEWED_BY VARCHAR(100) NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'FAMILY_OWNER_REVIEW_REQUIRED',
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (REQUEST_ID),
    UNIQUE KEY uq_uc090_family_payer_grant (APPROVAL_ID),
    CONSTRAINT chk_uc090_family_payer_candidate CHECK (
        ID_INSC > 0 AND STATUS='FAMILY_OWNER_REVIEW_REQUIRED'
        AND JSON_VALID(ALLOCATION_JSON)
        AND OCTET_LENGTH(ALLOCATION_JSON)<=1048576
        AND CHAR_LENGTH(FISCAL_PLAN_HASH)=64
        AND CHAR_LENGTH(SOURCE_FINGERPRINT)=64
        AND CHAR_LENGTH(ALLOCATION_HASH)=64
        AND CHAR_LENGTH(CUSTODY_HASH)=64
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Apply after family contract scope 000106, fiscal allocation 000107 and
-- independent grant migrations. An HMAC-authenticated staff principal needs
-- an unrevoked case grant UC090_SETTLE_FAMILY_PAYER to INSERT. No UPDATE or
-- DELETE permission should be issued to the runtime. No bank or customer
-- action is inferred from this immutable human review.
