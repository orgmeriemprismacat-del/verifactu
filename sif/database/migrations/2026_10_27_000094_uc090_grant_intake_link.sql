-- UC090 additive preparation. DO NOT APPLY until DEV schema/permissions reviewed.
-- Immutable, exclusive link from one submitted request to one independently
-- verified commercial approval and its frozen source hashes.
-- Neither row is a fiscal correction, a refund, a bank order or a credit.
-- Must be installed AFTER 2026_10_27_000093_uc090_postpayment_request.sql
-- and 2026_10_26_000090_uc090_postpay_commercial_approval.sql.
CREATE TABLE IF NOT EXISTS uc090_grant_intake_link (
    APPROVAL_ID VARCHAR(100) NOT NULL PRIMARY KEY,
    REQUEST_ID CHAR(36) NOT NULL,
    INTAKE_SOURCE_HASH CHAR(64) NOT NULL,
    APPROVAL_SNAPSHOT_HASH CHAR(64) NOT NULL,
    STATUS VARCHAR(40) NOT NULL DEFAULT 'BOUND_PENDING_FISCAL',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc090_link_request (REQUEST_ID),
    CONSTRAINT fk_uc090_link_approval FOREIGN KEY (APPROVAL_ID)
        REFERENCES uc090_postpayment_commercial_approval(APPROVAL_ID),
    CONSTRAINT fk_uc090_link_intake FOREIGN KEY (REQUEST_ID)
        REFERENCES uc090_postpayment_request(REQUEST_ID),
    CONSTRAINT chk_uc090_link_status CHECK (STATUS='BOUND_PENDING_FISCAL')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
