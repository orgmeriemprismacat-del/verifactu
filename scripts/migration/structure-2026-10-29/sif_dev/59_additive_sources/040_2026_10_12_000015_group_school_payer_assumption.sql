-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000015_group_school_payer_assumption.sql
-- Canonical SHA256: 3fa0c8ab963964e09942dc92c154bb6313a38136bb308c9fe90f3471ad51c134
-- Review group: 59_additive_sources

-- UC-006/015/016/021: assumption of ONLY reconciled unpaid GROUP debt.
-- Additive, deliberately separate from immutable factura, CHARGE and fund lots.
-- Never deploy/activate without the complete PAY/worker gate and E2E review.
CREATE TABLE IF NOT EXISTS group_school_payer_assumption (
    UUID_OPERATION CHAR(36) NOT NULL,
    IDPAG INT NOT NULL,
    SCHOOL_PARTY_REF VARCHAR(120) NOT NULL,
    AUTHORIZATION_REF VARCHAR(120) NOT NULL,
    AUTHORIZED_ACTOR VARCHAR(120) NOT NULL,
    EVIDENCE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    DECISION_VERSION INT NOT NULL,
    FISCAL_RECIPIENT_MODE VARCHAR(40) NOT NULL,
    ORIGINAL_SNAPSHOT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ORIGINAL_FAMILY_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ASSUMED_OUTSTANDING DECIMAL(12,2) NOT NULL,
    HISTORIC_CONFIRMED_CHARGES DECIMAL(12,2) NOT NULL,
    PARTICIPANTS_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'COMMITTED',
    COMMITTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_OPERATION),
    UNIQUE KEY uq_school_takeover_idpag (IDPAG),
    UNIQUE KEY uq_school_takeover_auth (AUTHORIZATION_REF),
    CONSTRAINT fk_school_takeover_operation FOREIGN KEY (UUID_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT chk_school_takeover_status CHECK (STATUS = 'COMMITTED'),
    CONSTRAINT chk_school_takeover_fiscal CHECK (FISCAL_RECIPIENT_MODE = 'PRESERVE_ORIGINAL'),
    CONSTRAINT chk_school_takeover_debt CHECK (
        ASSUMED_OUTSTANDING > 0
        AND HISTORIC_CONFIRMED_CHARGES >= 0
        AND DECISION_VERSION > 0
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
