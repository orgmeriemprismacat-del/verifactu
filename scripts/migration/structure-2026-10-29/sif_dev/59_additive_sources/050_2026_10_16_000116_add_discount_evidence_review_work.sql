-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_16_000116_add_discount_evidence_review_work.sql
-- Canonical SHA256: c8789910768a23633a0a472162da4ef17e4a21d0fdfe2d4d7fb7edf2f9b0c325
-- Review group: 59_additive_sources

-- UC-116 additive preparation only: do NOT execute without separate approval.
-- No default grants, sensitive reasons, original filenames or file bytes.
CREATE TABLE IF NOT EXISTS discount_evidence_access_grant (
    UUID_VALIDATION CHAR(36) NOT NULL,
    ACTOR_ID VARCHAR(100) NOT NULL,
    ACTION_CODE VARCHAR(30) NOT NULL,
    GRANTED_BY VARCHAR(100) NOT NULL,
    EXPIRES_AT DATETIME NOT NULL,
    REVOKED_AT DATETIME NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (UUID_VALIDATION, ACTOR_ID, ACTION_CODE),
    CONSTRAINT fk_uc116_grant_validation FOREIGN KEY (UUID_VALIDATION) REFERENCES discount_validation(UUID_VALIDATION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discount_evidence_work (
    REQUEST_ID VARCHAR(120) NOT NULL PRIMARY KEY,
    WORK_KIND VARCHAR(30) NOT NULL,
    UUID_VALIDATION CHAR(36) NOT NULL,
    UUID_EVIDENCE CHAR(36) NOT NULL,
    ACTOR_ID VARCHAR(100) NOT NULL,
    PAYLOAD_HASH CHAR(64) NOT NULL,
    PAYLOAD_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL,
    COMPLETED_AT DATETIME NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_uc116_work_kind (WORK_KIND, UUID_EVIDENCE),
    CONSTRAINT fk_uc116_work_evidence FOREIGN KEY (UUID_EVIDENCE) REFERENCES discount_evidence(UUID_EVIDENCE),
    CONSTRAINT fk_uc116_work_validation FOREIGN KEY (UUID_VALIDATION) REFERENCES discount_validation(UUID_VALIDATION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discount_evidence_hold (
    UUID_EVIDENCE CHAR(36) NOT NULL PRIMARY KEY,
    PLACED_BY VARCHAR(100) NOT NULL,
    REASON_CODE VARCHAR(60) NOT NULL,
    RELEASED_AT DATETIME NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_uc116_hold_evidence FOREIGN KEY (UUID_EVIDENCE) REFERENCES discount_evidence(UUID_EVIDENCE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
