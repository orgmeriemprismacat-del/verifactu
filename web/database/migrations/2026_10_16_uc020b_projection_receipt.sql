-- UC-020b: WEB-side durable CAS receipt. PREPARED ONLY, NOT APPLIED.
-- The SIF PRICE_PROJECTION and UC116 REVIEW live in a SEPARATE database.
-- Applying this DDL alone DOES NOT authorize the writer or payment cutover.
-- One immutable receipt per enrollment; a later price revision needs its own
-- explicit, authorized versioning flow, not a replacement of this receipt.
-- No personal cause, filename, evidence bytes, DNI, email, bearer or URLs.
CREATE TABLE IF NOT EXISTS uc020b_web_projection_receipt (
    ID_INSC BIGINT NOT NULL,
    UUID_VALIDATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UUID_OPERATION CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUEST_ID VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    DECISION_CODE VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PROPOSAL_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CONFIRMATION_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    QUOTE_REVISION VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    OLD_NET DECIMAL(12,2) NOT NULL,
    NEW_NET DECIMAL(12,2) NOT NULL,
    VALID_DESC TINYINT UNSIGNED NOT NULL,
    TIPUS_DESC TINYINT UNSIGNED NOT NULL,
    RECORDED_AT_UTC DATETIME NOT NULL,
    RECEIPT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (ID_INSC),
    UNIQUE KEY uq_uc020b_validation (UUID_VALIDATION),
    UNIQUE KEY uq_uc020b_request (REQUEST_ID),
    UNIQUE KEY uq_uc020b_receipt (RECEIPT_SHA256),
    KEY idx_uc020b_operation (UUID_OPERATION, RECORDED_AT_UTC),
    CONSTRAINT chk_uc020b_receipt_amount CHECK (OLD_NET > 0 AND NEW_NET > 0),
    CONSTRAINT chk_uc020b_receipt_decision CHECK (
        (DECISION_CODE = 'APPROVED' AND VALID_DESC = 1 AND TIPUS_DESC IN (5,6,7,8)) OR
        (DECISION_CODE = 'REJECTED' AND VALID_DESC = 2 AND TIPUS_DESC IN (0,1))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
