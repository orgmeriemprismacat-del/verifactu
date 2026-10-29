-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000012_add_withdrawn_course_debt_authorization.sql
-- Canonical SHA256: 1074b0d1384f557ac36f01fc990f3026c82bcb4c2fc707370ebfc56e186ae3b2
-- Review group: 59_additive_sources

-- Financial authorization proposal, NOT a Redsys checkout or a public link.
-- A separate fiscal confirmation and worker will be needed before PAY can charge.
-- This table does not change any invoice/payment/enrollment.
CREATE TABLE IF NOT EXISTS withdrawn_course_debt_authorization (
    UUID_AUTH CHAR(36) NOT NULL PRIMARY KEY,
    ID_INSC BIGINT NOT NULL,
    IDPAG INT NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    SNAPSHOT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATE VARCHAR(40) NOT NULL DEFAULT 'PREPARED_NOT_PAYABLE',
    ACTOR_ID VARCHAR(120) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    ACTIVE_ID_INSC BIGINT GENERATED ALWAYS AS (
        CASE WHEN STATE = 'PREPARED_NOT_PAYABLE' THEN ID_INSC ELSE NULL END
    ) STORED,
    UNIQUE KEY uq_withdrawn_active_origin (ACTIVE_ID_INSC),
    KEY idx_withdrawn_auth_invoice (UUID_FACTURA, STATE),
    KEY idx_withdrawn_auth_legacy (ID_INSC, IDPAG),
    CONSTRAINT fk_withdrawn_auth_invoice
      FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_withdrawn_auth_amount CHECK (AMOUNT > 0),
    CONSTRAINT chk_withdrawn_auth_state CHECK (
        STATE IN ('PREPARED_NOT_PAYABLE', 'CANCELLED', 'REVIEW_REQUIRED')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
