-- UC-002/UC-023: preserve the operator-visible bank for manual/transfer payments.
--
-- REFERENCIA_BANCARIA remains the external receipt/idempotency evidence.
-- BANK_NAME is descriptive metadata and must not be used as a deduplication key.

ALTER TABLE payment_transaction
    ADD COLUMN BANK_NAME VARCHAR(120) NULL AFTER REFERENCIA_BANCARIA;
