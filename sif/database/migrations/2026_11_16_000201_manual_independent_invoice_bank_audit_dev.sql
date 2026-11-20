-- SIF_DEV only. Inspect before applying; never run in factures/sif_pre.
USE sif_dev;
SELECT DATABASE() AS schema_name;
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
 ('factura','payment_transaction','payment_allocation','payment_external_receipt_claim');
-- The independent manual issuer is disabled by default, irrespective of DDL.
CREATE TABLE IF NOT EXISTS manual_invoice_independent_bank_audit (
  COMMAND_ID CHAR(36) NOT NULL PRIMARY KEY,
  BANK_REFERENCE VARCHAR(120) NOT NULL,
  BANK_NAME VARCHAR(12) NOT NULL,
  OPERATION_REASON VARCHAR(80) NOT NULL,
  AMOUNT DECIMAL(14,2) NOT NULL,
  MOVEMENT_DATE DATE NOT NULL,
  DRAFT_SHA256 CHAR(64) NOT NULL,
  ACTOR_ID VARCHAR(120) NOT NULL,
  UUID_FACTURA CHAR(36) NOT NULL,
  UUID_PAYMENT CHAR(36) NOT NULL,
  ATTESTATION_SOURCE VARCHAR(40) NOT NULL,
  ATTESTED_AT_UTC DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_manual_independent_bank_reference (BANK_REFERENCE),
  UNIQUE KEY uq_manual_independent_invoice (UUID_FACTURA),
  UNIQUE KEY uq_manual_independent_payment (UUID_PAYMENT),
  KEY idx_manual_independent_date (MOVEMENT_DATE,ATTESTED_AT_UTC),
  CONSTRAINT ck_manual_independent_attestation_source
    CHECK (ATTESTATION_SOURCE='HUMAN_BANK_VIEWED')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- REQUIRE: confirmed HMAC, operator role, private intra_dev read, unique
-- bank reference and central InvoiceService + PaymentActionGateway.
-- Set SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED=1 ONLY after HTTP/MySQL8
-- and simultaneous same-bank-reference concurrency tests.
