-- DEV-only independent manual F1 issued after the service but before payment.
-- This is NOT UC004 (which owns INSCRIPCIO origin invoices). No payment
-- transaction, bank reference or allocation may be invented at emission.
-- Apply only after backup and review of sif_dev; never automatically on PRE/PROD.
USE sif_dev;
SELECT DATABASE() AS schema_name;
CREATE TABLE IF NOT EXISTS manual_invoice_independent_pending_audit (
    COMMAND_ID CHAR(36) NOT NULL PRIMARY KEY,
    UUID_FACTURA CHAR(36) NOT NULL,
    OPERATION_REASON VARCHAR(80) NOT NULL,
    OPERATION_DATE DATE NOT NULL,
    TOTAL DECIMAL(14,2) NOT NULL,
    DRAFT_SHA256 CHAR(64) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ATTESTATION_SOURCE VARCHAR(40) NOT NULL,
    CONFIRMED_AT_UTC DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_manual_pending_invoice (UUID_FACTURA),
    KEY idx_manual_pending_operation_date (OPERATION_DATE),
    CONSTRAINT ck_manual_pending_source
        CHECK (ATTESTATION_SOURCE = 'HUMAN_SERVICE_COMPLETED')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED must stay 0 until MySQL/HTTP
-- concurrency, fiscal date, UC069, PDF/AEAT and payment assignment QA.
