-- UC029 DEV-only atomic credit settlement -> recoverable WEB projection.
-- Apply only after confirming the exact SIF schema and migration inventory.
-- In production the route is disabled; this additive schema is not a release authorization.
CREATE TABLE IF NOT EXISTS uc029_course_credit_handoff (
    UUID_COMMAND CHAR(36) NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    UUID_CREDIT CHAR(36) NOT NULL,
    UUID_PAYMENT CHAR(36) NOT NULL,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    PENDING_AT_CREATION DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(24) NOT NULL DEFAULT 'PENDING_WEB',
    ATTEMPTS INT UNSIGNED NOT NULL DEFAULT 0,
    LAST_ERROR_CODE VARCHAR(50) NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UPDATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    SYNCED_AT DATETIME NULL,
    PRIMARY KEY (UUID_COMMAND),
    UNIQUE KEY uq_uc029_credit_invoice (UUID_FACTURA),
    UNIQUE KEY uq_uc029_credit_payment (UUID_PAYMENT),
    KEY idx_uc029_credit_handoff_status (STATUS, UPDATED_AT),
    KEY idx_uc029_credit_handoff_insc (ID_INSC, IDPAG),
    CONSTRAINT chk_uc029_credit_amount CHECK (
      AMOUNT > 0 AND PENDING_AT_CREATION >= 0 AND ID_INSC > 0 AND IDPAG > 0
    ),
    CONSTRAINT chk_uc029_credit_handoff_status CHECK (
      STATUS IN ('PENDING_WEB','SYNCED','REVIEW')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
