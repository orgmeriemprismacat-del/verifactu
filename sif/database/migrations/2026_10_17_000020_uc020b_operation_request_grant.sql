-- UC-020b pending-case intake grant. PREPARED ONLY — NOT APPLIED.
-- No default grant; only an explicit administrator may provision a row.
-- Operation/subject scope is checked again under the registration lock.
-- No DNI, name, cause, file, email, price or payment token is stored here.
CREATE TABLE IF NOT EXISTS uc020b_operation_request_grant (
    -- Match commercial_operation.UUID_OPERATION charset/collation for FK validity.
    UUID_OPERATION CHAR(36) NOT NULL,
    SUBJECT_PARTY_KEY VARCHAR(100) NOT NULL,
    ACTOR_ID VARCHAR(100) NOT NULL,
    ACTION_CODE VARCHAR(40) NOT NULL,
    GRANTED_BY VARCHAR(100) NOT NULL,
    EXPIRES_AT DATETIME NOT NULL,
    REVOKED_AT DATETIME NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (UUID_OPERATION, SUBJECT_PARTY_KEY, ACTOR_ID, ACTION_CODE),
    KEY idx_uc020b_intake_expiry (EXPIRES_AT, REVOKED_AT),
    CONSTRAINT fk_uc020b_intake_operation FOREIGN KEY (UUID_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT chk_uc020b_intake_action CHECK (ACTION_CODE='REQUEST_SENSITIVE_DISCOUNT')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
