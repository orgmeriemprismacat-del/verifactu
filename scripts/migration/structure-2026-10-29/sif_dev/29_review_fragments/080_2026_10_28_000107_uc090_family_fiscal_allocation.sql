-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000107_uc090_family_fiscal_allocation.sql
-- Canonical SHA256: 03a448e704be0401eb2a4f0c143d18cf6925ff64f3aaf030754cc367689fded2
-- Review group: 29_review_fragments

-- Canonical source lines 5-24
CREATE TABLE IF NOT EXISTS uc090_family_fiscal_allocation (
    REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    APPROVAL_ID VARCHAR(100) NOT NULL,
    ID_INSC INT UNSIGNED NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    FAMILY_QUOTE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    GRANT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PLAN_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PLAN_JSON LONGTEXT NOT NULL,
    APPROVED_BY VARCHAR(100) NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'ALLOCATED_FISCAL_REVIEW',
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (REQUEST_ID),
    UNIQUE KEY uq_uc090_family_allocation_grant (APPROVAL_ID),
    CONSTRAINT chk_uc090_family_allocation CHECK (
        ID_INSC > 0 AND STATUS = 'ALLOCATED_FISCAL_REVIEW'
        AND JSON_VALID(PLAN_JSON) AND OCTET_LENGTH(PLAN_JSON) <= 1048576
        AND CHAR_LENGTH(PLAN_HASH) = 64
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
