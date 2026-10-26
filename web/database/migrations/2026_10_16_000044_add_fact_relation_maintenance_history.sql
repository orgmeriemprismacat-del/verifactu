-- UC-044 WEB side. Additive history; no backfill or change to existing mappings.
-- Execute only on the approved matching WEB database after explicit authorization.
CREATE TABLE fact_relation_maintenance_event (
    UUID_ITEM CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    UUID_RUN CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INPUT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLE VARCHAR(80) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    BEFORE_JSON JSON NOT NULL,
    AFTER_JSON JSON NOT NULL,
    RESULT_JSON JSON NOT NULL,
    RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_uc044_web_invoice (UUID_FACTURA,RECORDED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER uc044_history_no_update BEFORE UPDATE ON fact_relation_maintenance_event
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC044_HISTORY_IMMUTABLE';
CREATE TRIGGER uc044_history_no_delete BEFORE DELETE ON fact_relation_maintenance_event
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UC044_HISTORY_IMMUTABLE';

-- Dedicated maintenance account: SELECT on inscripcions and fact_rels;
-- UPDATE (FACTURA_RELACIONADA,SYNC_STATE) on fact_rels;
-- SELECT/INSERT only on fact_relation_maintenance_event. No DELETE, no UPDATE
-- UUID/document type/idempotency key, no enrollment/payment writes.
