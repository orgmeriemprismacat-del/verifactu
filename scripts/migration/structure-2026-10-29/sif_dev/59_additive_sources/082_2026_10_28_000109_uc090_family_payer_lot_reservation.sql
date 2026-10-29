-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000109_uc090_family_payer_lot_reservation.sql
-- Canonical SHA256: d8739df17b9ffd568f5af3829f2a753ad59d7b126bb57981e0e19164f8cfea81
-- Review group: 59_additive_sources

-- UC-090 N:M exact original-receipt reservation (PREPARED ONLY).
-- Follow 000108 (immutable approved payer allocation), never deploy by
-- creating this Git commit. An original movement may back ONLY ONE UC090
-- family surplus case; a later case must review original funds again.
-- Stronger than a row lock: uniqueness works across concurrent transactions.
CREATE TABLE IF NOT EXISTS uc090_family_payer_lot_reservation (
    UUID_MOVEMENT CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    APPROVAL_ID VARCHAR(100) NOT NULL,
    ALLOCATION_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    LINE_REF VARCHAR(80) NOT NULL,
    PAYER_PARTY_KEY VARCHAR(100) NOT NULL,
    RETURN_CENTS BIGINT UNSIGNED NOT NULL,
    RESERVATION_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_MOVEMENT),
    KEY idx_uc090_reserved_case (REQUEST_ID, UUID_MOVEMENT),
    CONSTRAINT fk_uc090_reserved_parent FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_family_payer_allocation (REQUEST_ID),
    CONSTRAINT chk_uc090_reserved_positive CHECK (RETURN_CENTS BETWEEN 1 AND 99999999999),
    CONSTRAINT chk_uc090_reserved_payer CHECK (CHAR_LENGTH(PAYER_PARTY_KEY) = 81
        AND PAYER_PARTY_KEY LIKE 'verified-receipt-%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Do not grant UPDATE or DELETE on this table. An uncertain COMMIT is
-- reconciled via the same request and locked status, not another allocation.
-- No payer consent, bank instruction, credit, refund or production activation.
