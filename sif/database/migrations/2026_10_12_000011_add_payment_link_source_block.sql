-- UC-006/021: block a commercial payment link by its original enrollment/IDPAG,
-- including links that have not created a Redsys intent yet.
-- Do not turn this off after using it: blocked sources need explicit replacement
-- authorization with a new version/token (NOT part of this migration).
CREATE TABLE IF NOT EXISTS payment_link_source_block (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    SOURCE_TYPE VARCHAR(30) NOT NULL,
    SOURCE_ID VARCHAR(64) NOT NULL,
    IDPAG INT NOT NULL,
    REASON_CODE VARCHAR(40) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    BLOCKED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_link_block_scope (SOURCE_TYPE, SOURCE_ID, IDPAG),
    KEY idx_link_block_payment_group (IDPAG, BLOCKED_AT),
    CONSTRAINT chk_link_block_source CHECK (SOURCE_TYPE IN ('CURS','USOC_ALUMNE')),
    CONSTRAINT chk_link_block_reason CHECK (
        REASON_CODE IN ('WITHDRAWAL','COURSE_CHANGE','PAYER_TRANSFER','ADMIN_INVALIDATION')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
