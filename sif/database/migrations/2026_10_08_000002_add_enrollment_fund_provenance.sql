-- UC-006. Exact provenance for enrollment-fund consumption.
-- A consuming movement (transfer/refund/credit/non-return) is partitioned over
-- the concrete incoming ledger movements that finance it. This preserves the
-- money trail across successive A -> B -> C course changes without copying or
-- mutating the original payment identity.

CREATE TABLE IF NOT EXISTS enrollment_fund_movement_provenance (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_MOVEMENT CHAR(36) NOT NULL,
    UUID_SOURCE_MOVEMENT CHAR(36) NOT NULL,
    RELATION_TYPE VARCHAR(20) NOT NULL DEFAULT 'CONSUMES',
    ORDRE INT NOT NULL,
    IMPORT DECIMAL(12,2) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    UNIQUE KEY uq_fund_provenance_source (
        UUID_MOVEMENT, UUID_SOURCE_MOVEMENT, RELATION_TYPE
    ),
    UNIQUE KEY uq_fund_provenance_order (
        UUID_MOVEMENT, RELATION_TYPE, ORDRE
    ),
    KEY idx_fund_provenance_source (
        UUID_SOURCE_MOVEMENT, RELATION_TYPE, CREATED_AT
    ),
    KEY idx_fund_provenance_consumer (
        UUID_MOVEMENT, RELATION_TYPE, ORDRE
    ),

    CONSTRAINT fk_fund_provenance_consumer
        FOREIGN KEY (UUID_MOVEMENT)
        REFERENCES enrollment_fund_movement(UUID_MOVEMENT),
    CONSTRAINT fk_fund_provenance_source
        FOREIGN KEY (UUID_SOURCE_MOVEMENT)
        REFERENCES enrollment_fund_movement(UUID_MOVEMENT),

    CONSTRAINT chk_fund_provenance_amount CHECK (IMPORT > 0),
    CONSTRAINT chk_fund_provenance_order CHECK (ORDRE > 0),
    CONSTRAINT chk_fund_provenance_type CHECK (
        RELATION_TYPE IN ('CONSUMES')
    ),
    CONSTRAINT chk_fund_provenance_not_self CHECK (
        UUID_MOVEMENT <> UUID_SOURCE_MOVEMENT
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
