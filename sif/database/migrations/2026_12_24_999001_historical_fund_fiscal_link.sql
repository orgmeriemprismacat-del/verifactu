-- PR #2227: additive fiscal attribution of an EXISTING economic lot.
-- Do not run until DEV schema/consumer acceptance. No payment or lot is copied.
CREATE TABLE IF NOT EXISTS historical_fund_fiscal_link (
    UUID_MOVEMENT CHAR(36) NOT NULL PRIMARY KEY,
    UUID_FACTURA CHAR(36) NOT NULL,
    ID_FACTURA_LINIA BIGINT NOT NULL,
    COMMAND_ID CHAR(36) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_historical_fiscal_invoice (UUID_FACTURA, ID_FACTURA_LINIA),
    KEY idx_historical_fiscal_command (COMMAND_ID),
    CONSTRAINT fk_historical_fund_original FOREIGN KEY (UUID_MOVEMENT)
        REFERENCES enrollment_fund_movement(UUID_MOVEMENT),
    CONSTRAINT fk_historical_fund_invoice FOREIGN KEY (UUID_FACTURA)
        REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_historical_fund_line FOREIGN KEY (ID_FACTURA_LINIA)
        REFERENCES factura_linia(ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per original movement. No synthesized economic movement; all fields
-- except initially NULL fiscal pointers are projected exactly as stored.
CREATE OR REPLACE ALGORITHM=MERGE SQL SECURITY INVOKER VIEW enrollment_fund_movement_fiscal AS
SELECT m.ID,m.UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,
       COALESCE(m.UUID_FACTURA,l.UUID_FACTURA) AS UUID_FACTURA,
       COALESCE(m.ID_FACTURA_LINIA,l.ID_FACTURA_LINIA) AS ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,m.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA
FROM enrollment_fund_movement m
LEFT JOIN historical_fund_fiscal_link l ON l.UUID_MOVEMENT=m.UUID_MOVEMENT;
