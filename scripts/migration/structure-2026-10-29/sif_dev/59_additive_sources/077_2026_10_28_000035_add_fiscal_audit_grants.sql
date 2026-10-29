-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000035_add_fiscal_audit_grants.sql
-- Canonical SHA256: d99d7a4057331a555a8471dcbcc6c0254c343ad7d2ac223572934c68c8ea91de
-- Review group: 59_additive_sources

-- UC035 consumes this minimal UC045/059 lifecycle. Versioned DDL only.
-- No environment migration, live grant or flag activation is authorized by this file.
-- Explicit immutable invoice scope; no PDF/UC080 grants or fiscal writes are reused.
-- Invoice existence and exact canonical UUIDs are checked by the service. No FK
-- assumes the collation/type of an environment's pre-existing factura column.
CREATE TABLE IF NOT EXISTS fiscal_audit_grant (
    UUID_GRANT CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    TOKEN_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    BENEFICIARY_ACTOR_ID VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    GRANTED_BY VARCHAR(120) COLLATE utf8mb4_bin NOT NULL,
    VALID_FROM DATETIME(6) NOT NULL,
    VALID_UNTIL DATETIME(6) NOT NULL,
    CAN_EXPORT TINYINT(1) NOT NULL DEFAULT 0,
    REASON VARCHAR(240) NOT NULL,
    VERSION BIGINT NOT NULL DEFAULT 1,
    REVOKED_AT DATETIME(6) NULL,
    REVOKED_BY VARCHAR(120) COLLATE utf8mb4_bin NULL,
    REVOKE_REASON VARCHAR(240) NULL,
    CREATED_AT DATETIME(6) NOT NULL,
    CREATE_REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    AUTHORIZATION_DIGEST CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UNIQUE KEY uq_fiscal_audit_grant_token (TOKEN_HASH),
    UNIQUE KEY uq_fiscal_audit_grant_request (CREATE_REQUEST_ID),
    UNIQUE KEY uq_fiscal_audit_grant_authority (AUTHORIZATION_DIGEST),
    KEY ix_fiscal_audit_grant_beneficiary (BENEFICIARY_ACTOR_ID, VALID_UNTIL),
    CONSTRAINT chk_fiscal_audit_grant_interval CHECK (VALID_UNTIL > VALID_FROM),
    CONSTRAINT chk_fiscal_audit_grant_export CHECK (CAN_EXPORT IN (0, 1)),
    CONSTRAINT chk_fiscal_audit_grant_version CHECK (VERSION >= 1),
    CONSTRAINT chk_fiscal_audit_grant_separation CHECK (BENEFICIARY_ACTOR_ID <> GRANTED_BY),
    CONSTRAINT chk_fiscal_audit_grant_revocation CHECK (
        (REVOKED_AT IS NULL AND REVOKED_BY IS NULL AND REVOKE_REASON IS NULL)
        OR (REVOKED_AT IS NOT NULL AND REVOKED_BY IS NOT NULL AND REVOKE_REASON IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_audit_grant_invoice (
    UUID_GRANT CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    PRIMARY KEY (UUID_GRANT, UUID_FACTURA),
    CONSTRAINT fk_fiscal_audit_grant_scope FOREIGN KEY (UUID_GRANT)
        REFERENCES fiscal_audit_grant(UUID_GRANT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
