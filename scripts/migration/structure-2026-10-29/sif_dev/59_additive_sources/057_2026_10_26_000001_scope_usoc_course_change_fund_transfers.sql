-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql
-- Canonical SHA256: 2c9399f1c5ef8d39164e82acd2c1ef202bebb429b1bdd8f4b4a44a1cff9f31d2
-- Review group: 59_additive_sources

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
