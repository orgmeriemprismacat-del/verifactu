-- C43: persistent number-allocation hold; empty/inactive by default.
-- DDL only. MigrationRunner qualifies partial/exact objects before recording.
-- Activation is a separate, explicitly reviewed LOCK TABLES operation.
-- No checkpoint, fiscal chain, invoice, grant, seed or migration-ledger write.
CREATE TABLE historical_invoice_coexistence_hold (
    SINGLETON_ID TINYINT UNSIGNED NOT NULL,
    STATE ENUM('ACTIVE','RELEASED') CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SERVER_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    TARGET_SCHEMA VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PERMIT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    DECISION_ID VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    POLICY_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SOURCE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACTIVATED_AT DATETIME(6) NOT NULL,
    PRIMARY KEY (SINGLETON_ID),
    CONSTRAINT chk_historical_coexistence_singleton CHECK (SINGLETON_ID = 1),
    CONSTRAINT chk_historical_coexistence_state CHECK (STATE IN ('ACTIVE','RELEASED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_fiscal_sequence_coexistence_insert
BEFORE INSERT ON fiscal_sequence
FOR EACH ROW
BEGIN
    DECLARE hold_state VARCHAR(8) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET hold_state = NULL;
    SELECT STATE INTO hold_state
    FROM historical_invoice_coexistence_hold
    WHERE SINGLETON_ID = 1
    FOR UPDATE;
    IF hold_state = 'ACTIVE' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'HISTORICAL_COEXISTENCE_ALLOCATION_HELD';
    END IF;
END;

CREATE TRIGGER trg_fiscal_sequence_coexistence_update
BEFORE UPDATE ON fiscal_sequence
FOR EACH ROW
BEGIN
    DECLARE hold_state VARCHAR(8) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET hold_state = NULL;
    SELECT STATE INTO hold_state
    FROM historical_invoice_coexistence_hold
    WHERE SINGLETON_ID = 1
    FOR UPDATE;
    IF hold_state = 'ACTIVE' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'HISTORICAL_COEXISTENCE_ALLOCATION_HELD';
    END IF;
END;
