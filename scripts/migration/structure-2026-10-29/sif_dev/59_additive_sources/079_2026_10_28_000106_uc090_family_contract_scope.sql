-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000106_uc090_family_contract_scope.sql
-- Canonical SHA256: c885df232e01ce9d4f7c5f309cc1a8979dc00b8c150dfd159610cac144d479eb
-- Review group: 59_additive_sources

-- PREPARED ONLY. No flags, grants or commercial/fiscal data are created.
-- One immutable full-contract source attachment per existing UC090 intake.
CREATE TABLE IF NOT EXISTS uc090_family_contract_scope (
    REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ID_INSC INT UNSIGNED NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ORIGINAL_QUOTE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SCOPE_JSON LONGTEXT NOT NULL,
    SCOPE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CAPTURED_BY VARCHAR(100) NOT NULL,
    CAPTURED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (REQUEST_ID),
    KEY idx_uc090_family_enrollment (ID_INSC),
    CONSTRAINT chk_uc090_family_contract_json CHECK (
        ID_INSC>0 AND JSON_VALID(SCOPE_JSON) AND OCTET_LENGTH(SCOPE_JSON)<=1048576
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- The application verifies the exact frozen intake and live per-case ACL
-- under locks. Runtime needs SELECT/INSERT here, not UPDATE or DELETE.
