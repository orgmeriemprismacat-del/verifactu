-- Additive SIF only. Existing course_change_fiscal_effect remains the anchor.
-- Install after course_change_fiscal_effect; do not activate any feature flag.
CREATE TABLE IF NOT EXISTS course_change_fiscal_effect_document (
    UUID_EVENT CHAR(36) NOT NULL,
    DOCUMENT_ROLE VARCHAR(16) NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    EVIDENCE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (UUID_EVENT,DOCUMENT_ROLE,UUID_FACTURA),
    UNIQUE KEY uq_uc071_fiscal_document_role (DOCUMENT_ROLE,UUID_FACTURA),
    CONSTRAINT fk_uc071_fiscal_document_event FOREIGN KEY (UUID_EVENT)
        REFERENCES course_change_fiscal_effect(UUID_EVENT),
    CONSTRAINT fk_uc071_fiscal_document_invoice FOREIGN KEY (UUID_FACTURA)
        REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_uc071_fiscal_document_role CHECK (DOCUMENT_ROLE IN ('ORIGINAL','RECTIFICATION','REPLACEMENT'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
