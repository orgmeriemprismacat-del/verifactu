-- DEV only. The historic entitats_resp group remains single-active and untouched.
-- Back up; apply manually in intra_dev, inspect grants; do not activate any flag.
USE intra_dev;
CREATE TABLE IF NOT EXISTS intra_manual_invoice_entity_contact (
  ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ID_ENTITAT INT NOT NULL,
  NOM VARCHAR(150) NOT NULL,
  COGNOMS VARCHAR(150) NOT NULL,
  CORREU VARCHAR(150) COLLATE utf8mb4_bin NOT NULL,
  CREATED_BY VARCHAR(120) NOT NULL,
  CREATED_UTC DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_mi_contact_entity_email (ID_ENTITAT,CORREU),
  KEY idx_mi_contact_entity (ID_ENTITAT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Grant SELECT on this table to existing INTRA/PAY dedicated readers.
-- Grant SELECT, INSERT to the existing dedicated manual entity writer only.
-- No UPDATE/DELETE or broader grants. Never use a global privileged account.
-- The writer joins creation and existing intra_manual_invoice_entity_audit in one tx.
