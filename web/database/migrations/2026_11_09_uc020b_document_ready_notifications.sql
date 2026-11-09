-- UC020b: durable post-custody enrollment notices. MySQL 8, web_dev ONLY.
-- Apply manually using phpMyAdmin AFTER verifying existing schema.
-- No DNI, discount category, email, document bytes, paths or SMTP secrets stored.
-- A CLAIMED or REVIEW_REQUIRED row is never auto-retried: SMTP ACK may be uncertain.
-- This migration is NOT a notification dispatch and is not applied by GitHub.
CREATE TABLE IF NOT EXISTS uc020b_document_ready_notification (
  ID_INSC INT NOT NULL,
  RECIPIENT_KIND ENUM('STUDENT','SECRETARIA','INSCRIPCIONS') NOT NULL,
  STATUS ENUM('PENDING','SENDING','SENT','MOCKED','REVIEW_REQUIRED') NOT NULL DEFAULT 'PENDING',
  CLAIM_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  ATTEMPTED_AT DATETIME(6) DEFAULT NULL,
  ACCEPTED_AT DATETIME(6) DEFAULT NULL,
  LAST_ERROR_CODE VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
      ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (ID_INSC,RECIPIENT_KIND),
  KEY idx_uc020b_notification_status (STATUS, UPDATED_AT),
  CONSTRAINT chk_uc020b_notification_claim CHECK
      (STATUS <> 'SENDING' OR CLAIM_UUID IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
