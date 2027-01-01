-- Candidate additive schema. Do not apply or backfill until the two-phase
-- issuer/replay/retirement integration is qualified. Historical rows UNKNOWN.
CREATE TABLE IF NOT EXISTS redsys_deferred_launch_custody (
    UUID_INTENT char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    DS_ORDER varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    PROTOCOL_VERSION tinyint unsigned NOT NULL,
    STATE enum('RESERVED','EXPOSED','RETIRED_UNEXPOSED') NOT NULL,
    TERMS_SHA256 char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CAPABILITY_SHA256 char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    RESERVED_AT datetime(6) NOT NULL,
    EXPOSED_AT datetime(6) NULL DEFAULT NULL,
    RETIRED_AT datetime(6) NULL DEFAULT NULL,
    PRIMARY KEY (UUID_INTENT), UNIQUE KEY uq_deferred_launch_order (DS_ORDER),
    CONSTRAINT fk_deferred_launch_intent FOREIGN KEY (UUID_INTENT) REFERENCES redsys_payment_intent (UUID_INTENT),
    CONSTRAINT chk_deferred_launch_version CHECK (PROTOCOL_VERSION=1),
    CONSTRAINT chk_deferred_launch_state CHECK ((STATE='RESERVED' AND EXPOSED_AT IS NULL AND RETIRED_AT IS NULL) OR (STATE='EXPOSED' AND EXPOSED_AT IS NOT NULL AND RETIRED_AT IS NULL) OR (STATE='RETIRED_UNEXPOSED' AND EXPOSED_AT IS NULL AND RETIRED_AT IS NOT NULL))
) ENGINE=InnoDB;
