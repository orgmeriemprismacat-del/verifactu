-- UC-044 SIF side. Preparation only: do not execute without deployment authorization.
-- One UUID_RUN / UUID_ITEM per explicitly confirmed mapping command.
-- This is independent of the TPV reconciliation_run/item tables.
CREATE TABLE fact_relation_maintenance_command (
    UUID_ITEM CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    UUID_RUN CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    KEY_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    UUID_FACTURA CHAR(36) NOT NULL,
    INPUT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INTENT_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PREPARED',
    RESULT_JSON JSON NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FINISHED_AT DATETIME(6) NULL,
    KEY idx_uc044_invoice (UUID_FACTURA,CREATED_AT),
    CONSTRAINT chk_uc044_status CHECK (STATUS IN ('PREPARED','APPLIED','NO_CHANGE','REVIEW_REQUIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configure a dedicated service account with SELECT/INSERT and column-limited
-- UPDATE (STATUS,RESULT_JSON,FINISHED_AT). No UPDATE on immutable intent columns,
-- no DELETE. Existing sif_audit_event/operational_event privileges: SELECT/INSERT.
-- No new fiscal write, payment, document or AEAT privileges are required.
