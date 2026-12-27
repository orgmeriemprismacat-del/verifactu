-- Additive UC004 owner journal. No data backfill, runtime setting, or grant.
-- Only native fiscal/payment transactions may append evidence. UUID_FACTURA
-- is the immutable economic origin even after a substitute fiscal document.
CREATE TABLE IF NOT EXISTS uc004_multiline_economic_event (
    ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    UUID_FACTURA CHAR(36) NOT NULL,
    EVENT_UUID CHAR(36) NOT NULL,
    EVENT_KIND VARCHAR(16) NOT NULL,
    ORIGINAL_SNAPSHOT_HASH CHAR(64) NOT NULL,
    EVENT_HASH CHAR(64) NOT NULL,
    EVENT_JSON JSON NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc004_multiline_event (EVENT_UUID),
    KEY idx_uc004_multiline_origin (UUID_FACTURA, ID),
    CONSTRAINT fk_uc004_multiline_origin FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
