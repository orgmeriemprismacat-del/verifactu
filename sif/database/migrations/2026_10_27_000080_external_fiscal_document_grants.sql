-- UC-080: External fiscal document grants, OFF until UC-102/UC-126
-- can provide authoritative individual identity and live representation.
-- This migration is versioned only; no environment DDL is executed here.
-- Times are UTC. Never persist bearer tokens in clear.
CREATE TABLE IF NOT EXISTS fiscal_document_access_grant (
    UUID_GRANT CHAR(36) NOT NULL PRIMARY KEY,
    TOKEN_HASH CHAR(64) NOT NULL,
    FACTURA_DOCUMENT_ID BIGINT NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    SUBJECT_TYPE VARCHAR(30) NOT NULL,
    SUBJECT_ID VARCHAR(120) NOT NULL,
    IDENTITY_BINDING_ID VARCHAR(120) NOT NULL,
    REPRESENTED_ENTITY_ID VARCHAR(120) NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    EXPIRES_AT DATETIME(6) NOT NULL,
    REVOKED_AT DATETIME(6) NULL,
    REVOKED_BY VARCHAR(120) NULL,
    ISSUED_BY VARCHAR(120) NOT NULL,
    ISSUANCE_EVIDENCE_ID VARCHAR(120) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc080_grant_token_hash (TOKEN_HASH),
    UNIQUE KEY uq_uc080_grant_approval_document (ISSUANCE_EVIDENCE_ID, FACTURA_DOCUMENT_ID),
    KEY idx_uc080_grant_scope (FACTURA_DOCUMENT_ID, UUID_FACTURA, STATUS),
    KEY idx_uc080_grant_subject (SUBJECT_TYPE, SUBJECT_ID, STATUS),
    KEY idx_uc080_grant_expiry (STATUS, EXPIRES_AT),
    CONSTRAINT fk_uc080_grant_document
        FOREIGN KEY (FACTURA_DOCUMENT_ID) REFERENCES factura_documents(ID),
    CONSTRAINT fk_uc080_grant_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
