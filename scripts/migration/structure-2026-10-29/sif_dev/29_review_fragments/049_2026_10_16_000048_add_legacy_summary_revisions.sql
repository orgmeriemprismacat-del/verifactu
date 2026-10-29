-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql
-- Canonical SHA256: 7993d4f7c8b444bd63549b0b5ef7a156a4faa033682677d32800e17a064a543d
-- Review group: 29_review_fragments

-- Canonical source lines 2-9
CREATE TABLE IF NOT EXISTS sif_legacy_summary_revision (
    UUID_FACTURA CHAR(36) NOT NULL PRIMARY KEY,
    VERSION_NO BIGINT NOT NULL DEFAULT 0,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    LAST_CHECKED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_legacy_summary_refresh (LAST_CHECKED_AT, UUID_FACTURA),
    CONSTRAINT fk_legacy_summary_revision_invoice FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Canonical source lines 11-11
ALTER TABLE sif_legacy_summary_projection ADD COLUMN SUPERSEDED_BY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL;
