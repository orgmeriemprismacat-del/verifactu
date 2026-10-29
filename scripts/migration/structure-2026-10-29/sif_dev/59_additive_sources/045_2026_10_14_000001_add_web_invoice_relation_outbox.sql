-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql
-- Canonical SHA256: 69de262736a672fb95456355d29c20b7d51aaf96246bdc71c03dc759d9ccec15
-- Review group: 59_additive_sources

-- Additive only. No historical backfill; no mutation of web.fact_rels.
-- Apply to each SIF environment before enabling SIF_WEB_FACT_RELS_OUTBOX_ENABLED.
CREATE TABLE IF NOT EXISTS web_invoice_relation_outbox (
    UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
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
    UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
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
