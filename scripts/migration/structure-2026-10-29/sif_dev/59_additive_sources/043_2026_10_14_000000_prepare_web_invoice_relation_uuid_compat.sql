-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql
-- Canonical SHA256: 75ee89b2ccf9922dcd5f4aef95278deb448e5200c2efd4a506ec948c8e95060d
-- Review group: 59_additive_sources

-- Authored 2026-10-25. Bootstrap ordering prelude for the immutable 000001 migration.
-- Deliberately sorts immediately before 2026_10_14_000001_add_web_invoice_relation_outbox.sql.
-- The historical SQL and its applied SHA256 are not modified.
-- Only creates absent outbox tables; never changes factura, UUID values, existing rows or WEB.
-- MigrationRunner validates the parent UUID and any existing outbox tables before this DDL.
SET @sif_web_outbox_uuid_charset = (
    SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='factura' AND COLUMN_NAME='UUID_FACTURA'
);
SET @sif_web_outbox_uuid_collation = (
    SELECT COLLATION_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='factura' AND COLUMN_NAME='UUID_FACTURA'
);
SET @sif_web_outbox_uuid_definition = CONCAT(
    'CHAR(36) CHARACTER SET ', @sif_web_outbox_uuid_charset,
    ' COLLATE ', @sif_web_outbox_uuid_collation, ' NOT NULL'
);

SET @sif_web_outbox_ddl = CONCAT(
    'CREATE TABLE IF NOT EXISTS web_invoice_relation_outbox (
    UUID_FACTURA ',
    @sif_web_outbox_uuid_definition,
    ',
    STATUS VARCHAR(24) NOT NULL DEFAULT ''PENDING'',
    ATTEMPTS INT UNSIGNED NOT NULL DEFAULT 0,
    NEXT_ATTEMPT_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    LEASE_TOKEN CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    LEASE_UNTIL DATETIME(6) NULL,
    LAST_CODE VARCHAR(80) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (UUID_FACTURA),
    KEY idx_web_invoice_relation_outbox_work (STATUS, NEXT_ATTEMPT_AT, LEASE_UNTIL),
    CONSTRAINT fk_web_invoice_relation_outbox_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_web_invoice_relation_outbox_state CHECK
        (STATUS IN (''PENDING'',''IN_PROGRESS'',''RETRY'',''DONE'',''REVIEW_REQUIRED'',''SKIPPED''))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE sif_web_outbox_statement FROM @sif_web_outbox_ddl;
EXECUTE sif_web_outbox_statement;
DEALLOCATE PREPARE sif_web_outbox_statement;

SET @sif_web_outbox_ddl = CONCAT(
    'CREATE TABLE IF NOT EXISTS web_invoice_relation_projection_event (
    ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    UUID_FACTURA ',
    @sif_web_outbox_uuid_definition,
    ',
    LEASE_TOKEN CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ATTEMPT INT UNSIGNED NOT NULL,
    RESULT_STATUS VARCHAR(24) NOT NULL,
    RESULT_CODE VARCHAR(80) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_web_invoice_relation_projection_lease (UUID_FACTURA, LEASE_TOKEN),
    KEY idx_web_invoice_relation_projection_document (UUID_FACTURA, ID),
    CONSTRAINT fk_web_invoice_relation_projection_event
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
PREPARE sif_web_outbox_statement FROM @sif_web_outbox_ddl;
EXECUTE sif_web_outbox_statement;
DEALLOCATE PREPARE sif_web_outbox_statement;

SET @sif_web_outbox_ddl = NULL;
SET @sif_web_outbox_uuid_definition = NULL;
SET @sif_web_outbox_uuid_charset = NULL;
SET @sif_web_outbox_uuid_collation = NULL;
