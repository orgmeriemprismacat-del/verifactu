-- Optional invoice scopes preserve payer provenance on an internal course transfer.
-- Existing generic transfers retain NULL scopes and their original behaviour.
ALTER TABLE enrollment_fund_movement
    ADD COLUMN SOURCE_UUID_FACTURA CHAR(36) NULL,
    ADD COLUMN DESTINATION_UUID_FACTURA CHAR(36) NULL,
    ADD CONSTRAINT fk_fund_transfer_source_invoice FOREIGN KEY (SOURCE_UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    ADD CONSTRAINT fk_fund_transfer_destination_invoice FOREIGN KEY (DESTINATION_UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    ADD CONSTRAINT chk_fund_transfer_invoice_scope CHECK (
        (SOURCE_UUID_FACTURA IS NULL AND DESTINATION_UUID_FACTURA IS NULL)
        OR (MOVEMENT_TYPE = 'INTERNAL_TRANSFER' AND SOURCE_UUID_FACTURA IS NOT NULL AND DESTINATION_UUID_FACTURA IS NOT NULL)
    );
