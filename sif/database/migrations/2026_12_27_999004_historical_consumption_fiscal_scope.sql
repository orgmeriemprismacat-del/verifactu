-- FAC044: durable attribution of an already-existing historical consumption.
-- DEV, after 999003, with writers disabled; no payment or ledger row updates.
CREATE TABLE historical_fund_consumption_scope (
    PROVENANCE_ID BIGINT NOT NULL PRIMARY KEY,
    UUID_SOURCE_MOVEMENT CHAR(36) NOT NULL,
    ID_FACTURA_LINIA BIGINT NOT NULL,
    COMMAND_ID CHAR(36) NOT NULL,
    EVIDENCE_SHA256 CHAR(64) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_historical_consumption_command (COMMAND_ID),
    CONSTRAINT fk_consumption_scope_edge FOREIGN KEY (PROVENANCE_ID)
        REFERENCES enrollment_fund_movement_provenance(ID),
    CONSTRAINT fk_consumption_scope_slice FOREIGN KEY (UUID_SOURCE_MOVEMENT,ID_FACTURA_LINIA)
        REFERENCES historical_fund_fiscal_slice(UUID_MOVEMENT,ID_FACTURA_LINIA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Only the confirmed historical owner appends the proof. The physical
-- relationship retains its original identity, amount, order and NULL scope.
DELIMITER $$
CREATE TRIGGER historical_consumption_scope_insert_guard
BEFORE INSERT ON historical_fund_consumption_scope FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM enrollment_fund_movement_provenance p
        JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
        JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
        JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=m.UUID_MOVEMENT
            AND s.ID_FACTURA_LINIA=NEW.ID_FACTURA_LINIA
        WHERE p.ID=NEW.PROVENANCE_ID AND p.UUID_SOURCE_MOVEMENT=NEW.UUID_SOURCE_MOVEMENT
            AND p.SOURCE_FISCAL_LINE_ID IS NULL AND p.RELATION_TYPE='CONSUMES'
            AND m.ID<c.ID AND m.ID_INSC_DESTI=c.ID_INSC_ORIGEN AND m.CURRENCY='EUR' AND c.CURRENCY='EUR'
            AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND p.IMPORT>0 AND p.IMPORT<=s.IMPORT
            AND ((c.MOVEMENT_TYPE='INTERNAL_TRANSFER' AND c.DESTINATION_UUID_FACTURA IS NOT NULL AND c.SOURCE_UUID_FACTURA=s.UUID_FACTURA)
                OR (c.MOVEMENT_TYPE IN ('REFUND_EXIT','CREDIT_CREATE') AND c.UUID_FACTURA=s.UUID_FACTURA))
            AND (SELECT COUNT(*) FROM historical_fund_fiscal_slice s2
                WHERE s2.UUID_MOVEMENT=m.UUID_MOVEMENT AND s2.UUID_FACTURA=s.UUID_FACTURA)=1
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Historical consumption fiscal scope lacks explicit original evidence';
    END IF;
END$$
CREATE TRIGGER historical_consumption_scope_update_guard
BEFORE UPDATE ON historical_fund_consumption_scope FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Historical consumption scope is immutable';
END$$
CREATE TRIGGER historical_consumption_scope_delete_guard
BEFORE DELETE ON historical_fund_consumption_scope FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Historical consumption scope is immutable';
END$$
DELIMITER ;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_provenance_logical_lot AS
SELECT p.ID,p.UUID_MOVEMENT,COALESCE(s.UUID_LOT,p.UUID_SOURCE_MOVEMENT) AS UUID_SOURCE_MOVEMENT,
       p.RELATION_TYPE,p.ORDRE,p.IMPORT,p.CREATED_AT,
       p.UUID_SOURCE_MOVEMENT AS ORIGINAL_UUID_SOURCE_MOVEMENT,
       COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA) AS SOURCE_FISCAL_LINE_ID
FROM enrollment_fund_movement_provenance p
LEFT JOIN historical_fund_consumption_scope h ON h.PROVENANCE_ID=p.ID
    AND h.UUID_SOURCE_MOVEMENT=p.UUID_SOURCE_MOVEMENT AND p.SOURCE_FISCAL_LINE_ID IS NULL
LEFT JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
    AND s.ID_FACTURA_LINIA=COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA);
