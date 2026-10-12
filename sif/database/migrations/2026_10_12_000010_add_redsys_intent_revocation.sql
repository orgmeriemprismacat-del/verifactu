-- Additive only; do not run on PRE/PROD without a separate migration gate.
-- The immutable course obligation, invoice and payment history are NOT touched.
CREATE TABLE IF NOT EXISTS redsys_payment_intent_revocation (
    UUID_INTENT CHAR(36) NOT NULL PRIMARY KEY,
    DS_ORDER VARCHAR(40) NOT NULL,
    IDPAG INT NOT NULL,
    SOURCE_TYPE VARCHAR(30) NOT NULL,
    SOURCE_ID VARCHAR(64) NOT NULL,
    REASON_CODE VARCHAR(40) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    REVOKED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_redsys_intent_revocation_order (DS_ORDER),
    KEY idx_redsys_intent_revocation_source (SOURCE_TYPE, SOURCE_ID, REVOKED_AT),
    CONSTRAINT fk_redsys_intent_revocation
        FOREIGN KEY (UUID_INTENT) REFERENCES redsys_payment_intent(UUID_INTENT),
    CONSTRAINT chk_redsys_intent_revocation_reason CHECK (
        REASON_CODE IN ('WITHDRAWAL', 'COURSE_CHANGE', 'PAYER_TRANSFER', 'ADMIN_INVALIDATION')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
