-- UC-016 / UC-091. Immutable commercial evidence for the group pricing
-- rule used when a fiscal group invoice is issued. This is deliberately
-- separate from the AEAT fiscal registration payload.

CREATE TABLE IF NOT EXISTS group_pricing_snapshot (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_FACTURA CHAR(36) NOT NULL,
    IDPAG BIGINT NOT NULL,
    SOURCE_TYPE VARCHAR(40) NOT NULL,
    ID_PREU BIGINT NOT NULL,
    PARTICIPANT_COUNT INT NOT NULL,
    TIER_MIN INT NOT NULL,
    TIER_MAX INT NULL,
    UNIT_BASE_AMOUNT DECIMAL(12,2) NOT NULL,
    UNIT_GROUP_AMOUNT DECIMAL(12,2) NOT NULL,
    GROUP_CREATED_FROM DATETIME NULL,
    GROUP_CREATED_TO DATETIME NULL,
    BASE_VALID_FROM DATETIME NULL,
    BASE_VALID_TO DATETIME NULL,
    TIER_VALID_FROM DATETIME NULL,
    TIER_VALID_TO DATETIME NULL,
    RULE_HASH CHAR(64) NOT NULL,
    SNAPSHOT_JSON JSON NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    UNIQUE KEY uq_group_pricing_invoice (UUID_FACTURA),
    KEY idx_group_pricing_idpag (IDPAG, CREATED_AT),
    KEY idx_group_pricing_rule_hash (RULE_HASH),

    CONSTRAINT fk_group_pricing_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_group_pricing_source
        CHECK (SOURCE_TYPE = 'descomptes_grup'),
    CONSTRAINT chk_group_pricing_counts
        CHECK (
            PARTICIPANT_COUNT > 0
            AND TIER_MIN > 0
            AND (TIER_MAX IS NULL OR TIER_MAX >= TIER_MIN)
        ),
    CONSTRAINT chk_group_pricing_amounts
        CHECK (
            UNIT_BASE_AMOUNT > 0
            AND UNIT_GROUP_AMOUNT > 0
            AND UNIT_GROUP_AMOUNT <= UNIT_BASE_AMOUNT
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
