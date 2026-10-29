-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000080_external_fiscal_document_grants.sql
-- Canonical SHA256: a84f8416bac40f4c5686dc09f6a9bc982d3792e4c008e2822082ed64ef06c167
-- Review group: 59_additive_sources

-- UC-080: External fiscal document grants, OFF until UC-102/UC-126
-- can provide authoritative individual identity and live representation.
-- This migration is versioned only; no environment DDL is executed here.
-- Times are UTC. Never persist bearer tokens in clear.
-- UC-102/126 fiscal-document-specific identity evidence. Never populated from
-- an email match, a mere course enrollment or a bearer token. Only a trusted
-- secretary verification process can provision/revoke a binding.
CREATE TABLE IF NOT EXISTS fiscal_document_identity_binding (
    IDENTITY_BINDING_ID VARCHAR(120) NOT NULL PRIMARY KEY,
    PROVIDER VARCHAR(30) NOT NULL,
    PROVIDER_ORIGIN VARCHAR(180) NOT NULL,
    PROVIDER_SUBJECT_ID VARCHAR(120) NOT NULL,
    SUBJECT_TYPE VARCHAR(30) NOT NULL,
    SUBJECT_ID VARCHAR(120) NOT NULL,
    VERIFIED_RECIPIENT_NIF VARCHAR(20) NULL,
    REPRESENTED_ENTITY_ID VARCHAR(120) NULL,
    VERIFIED_REPRESENTED_ENTITY_NIF VARCHAR(20) NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    EVIDENCE_ID VARCHAR(120) NOT NULL,
    VERIFIED_BY VARCHAR(120) NOT NULL,
    VALID_UNTIL DATETIME(6) NOT NULL,
    REVOKED_AT DATETIME(6) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_uc080_identity_principal (PROVIDER, PROVIDER_ORIGIN, PROVIDER_SUBJECT_ID, STATUS),
    KEY idx_uc080_identity_subject (SUBJECT_TYPE, SUBJECT_ID, STATUS)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_document_access_grant (
    UUID_GRANT CHAR(36) NOT NULL PRIMARY KEY,
    TOKEN_HASH CHAR(64) NOT NULL,
    FACTURA_DOCUMENT_ID BIGINT NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    RECIPIENT_NIF_HASH CHAR(64) NOT NULL,
    SUBJECT_TYPE VARCHAR(30) NOT NULL,
    SUBJECT_ID VARCHAR(120) NOT NULL,
    IDENTITY_BINDING_ID VARCHAR(120) NOT NULL,
    REPRESENTED_ENTITY_ID VARCHAR(120) NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    EXPIRES_AT DATETIME(6) NOT NULL,
    REVOKED_AT DATETIME(6) NULL,
    REVOKED_BY VARCHAR(120) NULL,
    LAST_ACCESSED_AT DATETIME(6) NULL,
    LAST_ACCESS_ID CHAR(36) NULL,
    ISSUED_BY VARCHAR(120) NOT NULL,
    ISSUANCE_EVIDENCE_ID VARCHAR(120) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc080_grant_token_hash (TOKEN_HASH),
    UNIQUE KEY uq_uc080_grant_approval_document (ISSUANCE_EVIDENCE_ID, FACTURA_DOCUMENT_ID),
    KEY idx_uc080_grant_scope (FACTURA_DOCUMENT_ID, UUID_FACTURA, STATUS),
    KEY idx_uc080_grant_subject (SUBJECT_TYPE, SUBJECT_ID, STATUS),
    KEY idx_uc080_grant_expiry (STATUS, EXPIRES_AT),
    CONSTRAINT fk_uc080_grant_identity
        FOREIGN KEY (IDENTITY_BINDING_ID) REFERENCES fiscal_document_identity_binding(IDENTITY_BINDING_ID),
    CONSTRAINT fk_uc080_grant_document
        FOREIGN KEY (FACTURA_DOCUMENT_ID) REFERENCES factura_documents(ID),
    CONSTRAINT fk_uc080_grant_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
