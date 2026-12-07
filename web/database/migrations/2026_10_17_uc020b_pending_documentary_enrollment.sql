-- UC-020b: create an independent WEB receipt for provisional course enrollment.
-- PREPARED ONLY, NOT APPLIED. Requires MySQL 8 and WEB.inscripcions InnoDB.
-- This receipt does NOT create an SIF operation or validation case, reserve
-- capacity, send mail, create an IDPAG, authorize payment, or issue an invoice.
-- No DNI, name, email, private documentary reason, filename or proof bytes.
CREATE TABLE IF NOT EXISTS uc020b_pending_enrollment_request (
  REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACADEMIC_KEY VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ID_INSC INT NOT NULL,
  QUOTE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  DISCOUNT_TYPE TINYINT UNSIGNED NOT NULL,
  GROSS_AMOUNT DECIMAL(10,2) NOT NULL,
  NET_AMOUNT DECIMAL(10,2) NOT NULL,
  CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (REQUEST_HASH),
  UNIQUE KEY uq_uc020b_pending_academic (ACADEMIC_KEY),
  UNIQUE KEY uq_uc020b_pending_insc (ID_INSC),
  CONSTRAINT chk_uc020b_pending_type CHECK (DISCOUNT_TYPE IN (5,6,7,8)),
  CONSTRAINT chk_uc020b_pending_amount CHECK (GROSS_AMOUNT>NET_AMOUNT AND NET_AMOUNT>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
