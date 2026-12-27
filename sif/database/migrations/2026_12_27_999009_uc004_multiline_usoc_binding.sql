-- UC004 DEV native approved student/entity split; no data backfill or flag changes.
CREATE TABLE IF NOT EXISTS uc004_multiline_usoc_binding (
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    QUOTE_HASH CHAR(64) NOT NULL,
    QUOTE_JSON JSON NOT NULL,
    PRIMARY KEY (ID_INSC),
    UNIQUE KEY uq_uc004_usoc_idpag (IDPAG),
    KEY ix_uc004_usoc_invoice (UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
