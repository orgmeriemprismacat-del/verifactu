-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql
-- Canonical SHA256: acb4c895f676cc0ef10204b270ebb395b598fc3d39fdf1deb991effad9626c3c
-- Review group: 59_additive_sources

-- UC-047: operational recovery only. No fiscal/payment backfill or mutation.
CREATE TABLE IF NOT EXISTS sif_legacy_summary_projection (
    PROJECTION_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    UUID_FACTURA CHAR(36) NOT NULL,
    UUID_PAYMENT CHAR(36) NULL,
    PAYLOAD_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    ATTEMPTS INT NOT NULL DEFAULT 0,
    LAST_ERROR_CODE VARCHAR(40) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_legacy_summary_status (STATUS, UPDATED_AT),
    KEY idx_legacy_summary_invoice (UUID_FACTURA),
    KEY idx_legacy_summary_payment (UUID_PAYMENT),
    CONSTRAINT fk_legacy_summary_invoice FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_legacy_summary_payment FOREIGN KEY (UUID_PAYMENT) REFERENCES payment_transaction(UUID_PAYMENT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sif_legacy_summary_projection_item (
    PROJECTION_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    SOURCE_TYPE VARCHAR(20) NOT NULL,
    SOURCE_ID BIGINT NOT NULL,
    RESULT VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    LAST_ERROR_CODE VARCHAR(40) NULL,
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (PROJECTION_KEY, SOURCE_TYPE, SOURCE_ID),
    KEY idx_legacy_summary_source (SOURCE_TYPE, SOURCE_ID, RESULT),
    CONSTRAINT fk_legacy_summary_item FOREIGN KEY (PROJECTION_KEY) REFERENCES sif_legacy_summary_projection(PROJECTION_KEY)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sif_legacy_summary_projection_event (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    PROJECTION_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACTION VARCHAR(30) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    REASON_CODE VARCHAR(120) NOT NULL,
    OUTCOMES_JSON JSON NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_legacy_summary_event (PROJECTION_KEY, ID),
    CONSTRAINT fk_legacy_summary_event FOREIGN KEY (PROJECTION_KEY) REFERENCES sif_legacy_summary_projection(PROJECTION_KEY)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
