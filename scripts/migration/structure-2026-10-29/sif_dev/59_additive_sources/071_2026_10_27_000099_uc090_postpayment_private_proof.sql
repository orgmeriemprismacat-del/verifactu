-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000099_uc090_postpayment_private_proof.sql
-- Canonical SHA256: 61685059ae45842f6bd1d8d8a2fff6e56c28e716bb483404ddad1a5d57a6fb93
-- Review group: 59_additive_sources

-- UC090 documentary proof upload, attachment, independent human review.
-- ADDITIVE ONLY, NOT APPLIED. Requires 000093 intake and 000095 case grants.
-- DO NOT seed any role, review, eligibility, amount or decision.
-- No proof bytes, personal cause, bank data or public filename in these rows.
-- Retention and cleanup require separate policy/worker and cannot be guessed.

CREATE TABLE IF NOT EXISTS uc090_postpayment_proof_upload (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    UPLOAD_ID CHAR(36) NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) NOT NULL,
    EVIDENCE_REF VARCHAR(200) NOT NULL,
    EVIDENCE_HASH CHAR(64) NOT NULL,
    EVIDENCE_SIZE_BYTES INT UNSIGNED NOT NULL,
    EVIDENCE_MIME VARCHAR(50) NOT NULL,
    UPLOADED_BY VARCHAR(100) NOT NULL,
    STATUS VARCHAR(20) NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc090_proof_upload_id (UPLOAD_ID),
    UNIQUE KEY uq_uc090_proof_upload_ref (EVIDENCE_REF),
    KEY idx_uc090_upload_actor (UPLOADED_BY, CREATED_AT),
    CONSTRAINT fk_uc090_proof_upload_request FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_request(REQUEST_ID),
    CONSTRAINT chk_uc090_proof_upload_status CHECK (STATUS IN ('PREPARED','READY')),
    CONSTRAINT chk_uc090_proof_upload_size CHECK (EVIDENCE_SIZE_BYTES BETWEEN 1 AND 2097152),
    CONSTRAINT chk_uc090_proof_upload_mime CHECK
        (EVIDENCE_MIME IN ('application/pdf','image/png','image/jpeg'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uc090_postpayment_proof_attachment (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) NOT NULL,
    EVIDENCE_REF VARCHAR(200) NOT NULL,
    EVIDENCE_HASH CHAR(64) NOT NULL,
    EVIDENCE_SIZE_BYTES INT UNSIGNED NOT NULL,
    EVIDENCE_MIME VARCHAR(50) NOT NULL,
    ATTACHED_BY VARCHAR(100) NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'READY_FOR_REVIEW',
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc090_proof_attachment_ref (EVIDENCE_REF),
    CONSTRAINT fk_uc090_proof_attachment_upload FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_proof_upload(REQUEST_ID),
    CONSTRAINT chk_uc090_proof_attachment_status CHECK (STATUS='READY_FOR_REVIEW'),
    CONSTRAINT chk_uc090_proof_attachment_size CHECK (EVIDENCE_SIZE_BYTES BETWEEN 1 AND 2097152),
    CONSTRAINT chk_uc090_proof_attachment_mime CHECK
        (EVIDENCE_MIME IN ('application/pdf','image/png','image/jpeg'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uc090_postpayment_proof_decision (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    RULE_REF VARCHAR(80) NOT NULL,
    RULE_VERSION VARCHAR(80) NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) NOT NULL,
    ATTACHMENT_HASH CHAR(64) NOT NULL,
    APPROVED_PRICE_HASH CHAR(64) NOT NULL,
    ORIGINAL_QUOTE_HASH CHAR(64) NOT NULL,
    REVIEWER_ID VARCHAR(100) NOT NULL,
    REVIEWED_AT DATETIME NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    EVIDENCE_HASH CHAR(64) NOT NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'AUTHORIZED',
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_uc090_proof_decision_attachment FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_proof_attachment(REQUEST_ID),
    CONSTRAINT fk_uc090_proof_decision_rule FOREIGN KEY
        (DISCOUNT_TYPE, RULE_REF, RULE_VERSION)
        REFERENCES uc090_postpayment_rule_registry(DISCOUNT_TYPE,RULE_REF,RULE_VERSION),
    CONSTRAINT chk_uc090_proof_decision_state CHECK (STATUS='AUTHORIZED')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
