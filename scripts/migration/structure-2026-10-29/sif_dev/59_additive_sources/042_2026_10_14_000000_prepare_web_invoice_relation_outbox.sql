-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql
-- Canonical SHA256: 671c4198def551559ed5dc1efc96020ee4fe995a0689230cee524fa332bdacaf
-- Review group: 59_additive_sources

-- Additive compatibility bootstrap for the canonical factura UUID column.
-- Intentionally sorts immediately BEFORE 2026_10_14_000001_add_web_invoice_relation_outbox.sql.
-- Preserve that historical file/hash: its CREATE IF NOT EXISTS becomes a no-op.
-- Handles clean installations and retries after its FK-3780 failure without
-- altering existing tables, data or migration ledger entries.
-- Additive only. No historical backfill; no mutation of web.fact_rels.
-- Apply to each SIF environment before enabling SIF_WEB_FACT_RELS_OUTBOX_ENABLED.
CREATE TABLE IF NOT EXISTS web_invoice_relation_outbox (
    UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    STATUS VARCHAR(24) NOT NULL DEFAULT 'PENDING',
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
        (STATUS IN ('PENDING','IN_PROGRESS','RETRY','DONE','REVIEW_REQUIRED','SKIPPED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Immutable result evidence. No payload containing student or billing data.
CREATE TABLE IF NOT EXISTS web_invoice_relation_projection_event (
    ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    LEASE_TOKEN CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ATTEMPT INT UNSIGNED NOT NULL,
    RESULT_STATUS VARCHAR(24) NOT NULL,
    RESULT_CODE VARCHAR(80) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_web_invoice_relation_projection_lease (UUID_FACTURA, LEASE_TOKEN),
    KEY idx_web_invoice_relation_projection_document (UUID_FACTURA, ID),
    CONSTRAINT fk_web_invoice_relation_projection_event
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
