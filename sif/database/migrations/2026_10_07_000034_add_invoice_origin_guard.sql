-- UC-003 / UC-004: durable transaction-scoped serialization key for invoice origins.
--
-- Both invoice-before-payment issuance (UC-004) and Redsys processing (UC-003)
-- lock the same business origin before deciding whether a new invoice may be
-- created. This avoids relying on InnoDB gap locks and keeps the lock order
-- stable before fiscal sequence/chain locks.

CREATE TABLE IF NOT EXISTS invoice_origin_guard (
    SOURCE_TYPE VARCHAR(30) NOT NULL,
    SOURCE_ID BIGINT NOT NULL,
    UPDATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (SOURCE_TYPE, SOURCE_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
