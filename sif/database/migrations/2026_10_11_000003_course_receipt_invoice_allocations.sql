-- Additive detail for a single bank receipt allocated across course invoices.
-- The existing header retains one representative invoice for legacy consumers.
CREATE TABLE IF NOT EXISTS course_payment_fiscal_allocation (
    DS_ORDER VARCHAR(40) NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    IMPORT_ASSIGNAT DECIMAL(12,2) NOT NULL,
    FISCAL_TYPE VARCHAR(32) NOT NULL,
    PRIMARY KEY (DS_ORDER, UUID_FACTURA),
    CONSTRAINT fk_course_receipt_allocation_header
        FOREIGN KEY (DS_ORDER) REFERENCES course_payment_fiscal_link(DS_ORDER),
    CONSTRAINT fk_course_receipt_allocation_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_course_receipt_allocation_positive CHECK (IMPORT_ASSIGNAT > 0),
    CONSTRAINT chk_course_receipt_allocation_type CHECK (
        FISCAL_TYPE IN ('ADVANCE','INSTALLMENT_INVOICE','FULL_PAYMENT_INVOICE','INVOICE_COLLECTION')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
