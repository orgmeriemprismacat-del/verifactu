-- Additive projection acknowledgement. No feature flag or historical backfill.
CREATE TABLE IF NOT EXISTS uc004_multiline_web_ack (
    UUID_FACTURA CHAR(36) NOT NULL,
    SNAPSHOT_HASH CHAR(64) NOT NULL,
    MEMBER_JSON JSON NOT NULL,
    PRIMARY KEY (UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
