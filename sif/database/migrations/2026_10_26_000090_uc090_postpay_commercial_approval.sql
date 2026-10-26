-- UC-090 proposed schema only. DO NOT APPLY without separate authorization.
-- Immutable commercial approval after a confirmed CHARGE, distinct from
-- UC-116's non-fiscal/prepayment discount_documentary_projection.
-- Stores private evidence reference + hash, NEVER evidence file contents.
-- Does not grant a payer refund/credit, issue or rectify a fiscal document,
-- change a price, emit a notification, or authorize financial operations.
CREATE TABLE IF NOT EXISTS uc090_postpayment_commercial_approval (
    APPROVAL_ID VARCHAR(100) NOT NULL PRIMARY KEY,
    REQUEST_ID VARCHAR(120) NOT NULL,
    SOURCE_REF VARCHAR(120) NOT NULL,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    LINE_REF VARCHAR(80) NOT NULL,
    RULE_REF VARCHAR(80) NOT NULL,
    RULE_VERSION VARCHAR(80) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    APPROVED_BY VARCHAR(100) NOT NULL,
    APPROVED_AT DATETIME NOT NULL,
    ORIGINAL_QUOTE_HASH CHAR(64) NOT NULL,
    EVIDENCE_REF VARCHAR(200) NOT NULL,
    EVIDENCE_HASH CHAR(64) NOT NULL,
    SOURCE_SNAPSHOT_HASH CHAR(64) NOT NULL,
    BEFORE_NET_CENTS BIGINT UNSIGNED NOT NULL,
    AFTER_NET_CENTS BIGINT UNSIGNED NOT NULL,
    CANDIDATE_REDUCTION_CENTS BIGINT UNSIGNED NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'PENDING_FISCAL_REVIEW',
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_uc090_postpay_request (REQUEST_ID),
    UNIQUE KEY uq_uc090_postpay_source (SOURCE_REF),
    KEY idx_uc090_postpay_enrollment (ID_INSC, APPROVED_AT),
    KEY idx_uc090_postpay_charge (UUID_PAYMENT),
    KEY idx_uc090_postpay_status (STATUS, CREATED_AT),
    CONSTRAINT fk_uc090_postpay_charge FOREIGN KEY (UUID_PAYMENT)
        REFERENCES payment_transaction(UUID_PAYMENT),
    CONSTRAINT chk_uc090_postpay_amounts CHECK (
        BEFORE_NET_CENTS > AFTER_NET_CENTS
        AND CANDIDATE_REDUCTION_CENTS = BEFORE_NET_CENTS - AFTER_NET_CENTS
    ),
    CONSTRAINT chk_uc090_postpay_pending CHECK (STATUS = 'PENDING_FISCAL_REVIEW')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
