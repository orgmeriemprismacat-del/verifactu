-- #2227: logical fiscal lot identity and exact provenance of its consumption.
-- No new enrollment_fund_movement or payment_transaction is created here.
-- Apply in DEV only, after 999001 and 999002, with writers disabled.
ALTER TABLE historical_fund_fiscal_slice ADD COLUMN UUID_LOT CHAR(36) NULL;
UPDATE historical_fund_fiscal_slice
SET UUID_LOT=LOWER(CONCAT(
    SUBSTRING(SHA2(CONCAT('HISTORICAL_FISCAL_LOT|',UUID_MOVEMENT,'|',ID_FACTURA_LINIA),256),1,8),'-',
    SUBSTRING(SHA2(CONCAT('HISTORICAL_FISCAL_LOT|',UUID_MOVEMENT,'|',ID_FACTURA_LINIA),256),9,4),'-5',
    SUBSTRING(SHA2(CONCAT('HISTORICAL_FISCAL_LOT|',UUID_MOVEMENT,'|',ID_FACTURA_LINIA),256),14,3),'-8',
    SUBSTRING(SHA2(CONCAT('HISTORICAL_FISCAL_LOT|',UUID_MOVEMENT,'|',ID_FACTURA_LINIA),256),18,3),'-',
    SUBSTRING(SHA2(CONCAT('HISTORICAL_FISCAL_LOT|',UUID_MOVEMENT,'|',ID_FACTURA_LINIA),256),21,12)))
WHERE UUID_LOT IS NULL;
ALTER TABLE historical_fund_fiscal_slice
    MODIFY COLUMN UUID_LOT CHAR(36) NOT NULL,
    ADD UNIQUE KEY uq_historical_fiscal_lot (UUID_LOT);

-- The original physical UUID remains a foreign key. A consuming movement may
-- reference different fiscal slices of the same original physical receipt.
-- Unsliced historical/canonical provenance retains the existing uniqueness.
ALTER TABLE enrollment_fund_movement_provenance
    ADD COLUMN SOURCE_FISCAL_LINE_ID BIGINT NULL,
    ADD COLUMN SOURCE_FISCAL_SCOPE BIGINT GENERATED ALWAYS AS (COALESCE(SOURCE_FISCAL_LINE_ID,0)) STORED,
    DROP INDEX uq_fund_provenance_source,
    ADD UNIQUE KEY uq_fund_provenance_source_scope
        (UUID_MOVEMENT, UUID_SOURCE_MOVEMENT, RELATION_TYPE, SOURCE_FISCAL_SCOPE),
    ADD CONSTRAINT fk_fund_provenance_fiscal_slice FOREIGN KEY (UUID_SOURCE_MOVEMENT,SOURCE_FISCAL_LINE_ID)
        REFERENCES historical_fund_fiscal_slice(UUID_MOVEMENT,ID_FACTURA_LINIA);

-- Logical view for readers that explicitly consume/trace lots. UUID_MOVEMENT
-- is a stable logical allocation identity, not a physical ledger/receipt UUID.
-- The original amount is never copied into a second active economic lot.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_movement_logical_lot AS
SELECT m.ID,m.UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,m.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,
       m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,
       m.UUID_MOVEMENT AS ORIGINAL_UUID_MOVEMENT, CAST(NULL AS SIGNED) AS SOURCE_FISCAL_LINE_ID
FROM enrollment_fund_movement_fiscal m
WHERE NOT EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
UNION ALL
SELECT m.ID,s.UUID_LOT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,s.UUID_FACTURA,s.ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,s.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,
       m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,m.UUID_MOVEMENT,s.ID_FACTURA_LINIA
FROM enrollment_fund_movement_fiscal m
JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=m.UUID_MOVEMENT;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_provenance_logical_lot AS
SELECT p.ID,p.UUID_MOVEMENT,COALESCE(s.UUID_LOT,p.UUID_SOURCE_MOVEMENT) AS UUID_SOURCE_MOVEMENT,
       p.RELATION_TYPE,p.ORDRE,p.IMPORT,p.CREATED_AT,
       p.UUID_SOURCE_MOVEMENT AS ORIGINAL_UUID_SOURCE_MOVEMENT,p.SOURCE_FISCAL_LINE_ID
FROM enrollment_fund_movement_provenance p
LEFT JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
    AND s.ID_FACTURA_LINIA=p.SOURCE_FISCAL_LINE_ID;

-- An unadapted legacy writer must never consume the unsplit economic lot,
-- nor reverse the original direct receipt behind existing fiscal ownership.
DELIMITER $$
CREATE TRIGGER historical_fiscal_provenance_insert_guard
BEFORE INSERT ON enrollment_fund_movement_provenance FOR EACH ROW
BEGIN
    IF NEW.SOURCE_FISCAL_LINE_ID IS NULL AND EXISTS (
        SELECT 1 FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=NEW.UUID_SOURCE_MOVEMENT
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Historical fiscal slice identity required';
    END IF;
END$$
CREATE TRIGGER historical_fiscal_raw_reversal_guard
BEFORE INSERT ON enrollment_fund_movement FOR EACH ROW
BEGIN
    IF NEW.MOVEMENT_TYPE='REVERSAL' AND EXISTS (
        SELECT 1 FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=NEW.REVERSES_UUID_MOVEMENT
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Historical attributed receipt requires scoped fiscal exit';
    END IF;
END$$
DELIMITER ;
