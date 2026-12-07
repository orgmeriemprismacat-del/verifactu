-- UC130-RF-1: REVIEW CANDIDATE ONLY. DO NOT APPLY TO HOSTING.
-- Requires all nine existing coverage tables to be InnoDB on a writable primary
-- with no incoming replication channel. Global serialization affects all SIF
-- receipt/coverage writes and needs owner/performance/grants review.
-- The PHP adapter attests the exact triggers while retaining table metadata
-- locks, preventing DDL/TRUNCATE/trigger removal during the commercial callback.
-- This is a SIF-writer fence, not a distributed or bank transaction.
-- Install exactly once in the SIF schema after review, never automatically.
-- No DROP TRIGGER, historical fiscal UPDATE, flag activation or user grant here.
-- The tested fence identity needs SELECT on coverage/mutex tables, UPDATE only
-- on the mutex for locking-SELECT compatibility, REPLICATION CLIENT to attest
-- primary topology, and table-scoped TRIGGER privileges to inspect definitions.
-- TRIGGER also permits trigger DDL: this is NOT a read-only account. Review that
-- capability separately; do not grant direct financial INSERT/UPDATE/DELETE.
CREATE TABLE uc130_receipt_fence_mutex (
    mutex_id TINYINT UNSIGNED NOT NULL,
    protocol_version VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (mutex_id),
    CONSTRAINT uc130_receipt_fence_singleton CHECK (mutex_id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO uc130_receipt_fence_mutex (mutex_id, protocol_version)
VALUES (1, 'UC130-RF-1');

DELIMITER $$

CREATE TRIGGER trg_uc130_rf_payment_transaction_bi
BEFORE INSERT ON `payment_transaction` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_payment_transaction_bu
BEFORE UPDATE ON `payment_transaction` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_payment_transaction_bd
BEFORE DELETE ON `payment_transaction` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_payment_allocation_bi
BEFORE INSERT ON `payment_allocation` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_payment_allocation_bu
BEFORE UPDATE ON `payment_allocation` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_payment_allocation_bd
BEFORE DELETE ON `payment_allocation` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_factura_bi
BEFORE INSERT ON `factura` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_factura_bu
BEFORE UPDATE ON `factura` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_factura_bd
BEFORE DELETE ON `factura` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_factura_linia_bi
BEFORE INSERT ON `factura_linia` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_factura_linia_bu
BEFORE UPDATE ON `factura_linia` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_factura_linia_bd
BEFORE DELETE ON `factura_linia` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_fact_rels_bi
BEFORE INSERT ON `fact_rels` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_fact_rels_bu
BEFORE UPDATE ON `fact_rels` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_fact_rels_bd
BEFORE DELETE ON `fact_rels` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_payment_intent_bi
BEFORE INSERT ON `redsys_payment_intent` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_payment_intent_bu
BEFORE UPDATE ON `redsys_payment_intent` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_payment_intent_bd
BEFORE DELETE ON `redsys_payment_intent` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_notifications_bi
BEFORE INSERT ON `redsys_notifications` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_notifications_bu
BEFORE UPDATE ON `redsys_notifications` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_notifications_bd
BEFORE DELETE ON `redsys_notifications` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_callback_queue_bi
BEFORE INSERT ON `redsys_callback_queue` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_callback_queue_bu
BEFORE UPDATE ON `redsys_callback_queue` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_callback_queue_bd
BEFORE DELETE ON `redsys_callback_queue` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_verified_intent_retirement_bi
BEFORE INSERT ON `redsys_verified_intent_retirement` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_verified_intent_retirement_bu
BEFORE UPDATE ON `redsys_verified_intent_retirement` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

CREATE TRIGGER trg_uc130_rf_redsys_verified_intent_retirement_bd
BEFORE DELETE ON `redsys_verified_intent_retirement` FOR EACH ROW
BEGIN
    DECLARE selected_version VARCHAR(32) DEFAULT NULL;
    SELECT protocol_version INTO selected_version
      FROM uc130_receipt_fence_mutex WHERE mutex_id = 1 FOR UPDATE;
    IF selected_version IS NULL OR BINARY selected_version <> BINARY 'UC130-RF-1' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130_FENCE_NOT_INSTALLED';
    END IF;
END$$

DELIMITER ;
