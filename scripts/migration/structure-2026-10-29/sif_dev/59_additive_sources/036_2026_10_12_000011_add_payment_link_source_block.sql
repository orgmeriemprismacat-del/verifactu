-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000011_add_payment_link_source_block.sql
-- Canonical SHA256: e148d0d34f34d30009730541b64c0864c72e730f58406e3569fbf0ccdae6689e
-- Review group: 59_additive_sources

-- UC-006/021: block a commercial payment link by its original enrollment/IDPAG,
-- including links that have not created a Redsys intent yet.
-- Do not turn this off after using it: blocked sources need explicit replacement
-- authorization with a new version/token (NOT part of this migration).
CREATE TABLE IF NOT EXISTS payment_link_source_block (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    SOURCE_TYPE VARCHAR(30) NOT NULL,
    SOURCE_ID VARCHAR(64) NOT NULL,
    IDPAG INT NOT NULL,
    REASON_CODE VARCHAR(40) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    BLOCKED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_link_block_scope (SOURCE_TYPE, SOURCE_ID, IDPAG),
    KEY idx_link_block_payment_group (IDPAG, BLOCKED_AT),
    CONSTRAINT chk_link_block_source CHECK (SOURCE_TYPE IN ('CURS','USOC_ALUMNE')),
    CONSTRAINT chk_link_block_reason CHECK (
        REASON_CODE IN ('WITHDRAWAL','COURSE_CHANGE','PAYER_TRANSFER','ADMIN_INVALIDATION')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
