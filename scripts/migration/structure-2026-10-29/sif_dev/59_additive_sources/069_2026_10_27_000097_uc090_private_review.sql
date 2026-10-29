-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000097_uc090_private_review.sql
-- Canonical SHA256: 7d4418d7cd6097e5a179c9d6b77e0c958fd93b757686aa8f94ad45ed3cef28ee
-- Review group: 59_additive_sources

-- UC090 private proof receipt for an independently reviewed late discount.
-- PREPARED ONLY: do not apply until DEV schema and role grants reviewed.
-- No default rows and no document bytes or public file URLs in SIF.
-- Requires 000093 intake, 000095 authorized rules and 000096 approved price.
CREATE TABLE IF NOT EXISTS uc090_postpayment_reviewed_proof (
    REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    DISCOUNT_TYPE SMALLINT UNSIGNED NOT NULL,
    RULE_REF VARCHAR(80) NOT NULL,
    RULE_VERSION VARCHAR(80) NOT NULL,
    ORIGINAL_QUOTE_HASH CHAR(64) NOT NULL,
    APPROVED_PRICE_HASH CHAR(64) NOT NULL,
    REVIEWER_ID VARCHAR(100) NOT NULL,
    REVIEWED_AT DATETIME NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    EVIDENCE_REF VARCHAR(200) NOT NULL,
    EVIDENCE_HASH CHAR(64) NOT NULL,
    EVIDENCE_SIZE_BYTES INT UNSIGNED NOT NULL,
    EVIDENCE_MIME VARCHAR(50) NOT NULL,
    ELIGIBILITY_CONFIRMED TINYINT UNSIGNED NOT NULL,
    RETROACTIVITY_CONFIRMED TINYINT UNSIGNED NOT NULL,
    SUBJECT_CONFIRMED TINYINT UNSIGNED NOT NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'APPROVED',
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_uc090_private_review_price FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_approved_price(REQUEST_ID),
    CONSTRAINT fk_uc090_private_review_rule FOREIGN KEY
        (DISCOUNT_TYPE,RULE_REF,RULE_VERSION)
        REFERENCES uc090_postpayment_rule_registry(DISCOUNT_TYPE,RULE_REF,RULE_VERSION),
    CONSTRAINT chk_uc090_review_size CHECK (EVIDENCE_SIZE_BYTES BETWEEN 1 AND 2097152),
    CONSTRAINT chk_uc090_review_mime CHECK (EVIDENCE_MIME IN ('image/jpeg','image/png','application/pdf')),
    CONSTRAINT chk_uc090_review_flags CHECK (ELIGIBILITY_CONFIRMED=1 AND
        RETROACTIVITY_CONFIRMED=1 AND SUBJECT_CONFIRMED=1),
    CONSTRAINT chk_uc090_review_status CHECK (STATUS='APPROVED')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
