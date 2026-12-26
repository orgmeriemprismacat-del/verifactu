-- Shared original IDPAG cancellation scope. No runtime flag or data changes.
ALTER TABLE payment_link_source_block DROP CHECK chk_link_block_source,
    ADD CONSTRAINT chk_link_block_source CHECK (SOURCE_TYPE IN ('CURS','USOC_ALUMNE','PACK','GRUP'));
