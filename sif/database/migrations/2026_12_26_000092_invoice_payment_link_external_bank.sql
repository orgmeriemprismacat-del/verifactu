-- External UC112 bank attestation, distinct from signed callback denial.
ALTER TABLE invoice_payment_link_retirement
    ADD COLUMN BANK_REFERENCE VARCHAR(180) NULL,
    ADD COLUMN BANK_VERIFIED_AT DATETIME NULL,
    ADD CONSTRAINT chk_invoice_retirement_external CHECK
       ((BANK_REFERENCE IS NULL AND BANK_VERIFIED_AT IS NULL) OR
        (BANK_REFERENCE IS NOT NULL AND BANK_VERIFIED_AT IS NOT NULL));
