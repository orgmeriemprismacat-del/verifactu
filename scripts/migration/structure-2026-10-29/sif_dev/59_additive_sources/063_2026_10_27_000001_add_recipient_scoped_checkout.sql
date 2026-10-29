-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000001_add_recipient_scoped_checkout.sql
-- Canonical SHA256: ed7bbb926a95c03c380c0cc1e710679907e89f844a6119115113ab96f6b5e91c
-- Review group: 59_additive_sources

-- UC-088: immutable per-line fiscal binding and independent bank requests.
-- Participant/payer references and historic commercial operation pointers stay intact.
CREATE TABLE IF NOT EXISTS commercial_operation_line_recipient (
    UUID_LINE CHAR(36) NOT NULL PRIMARY KEY,
    UUID_OPERATION CHAR(36) NOT NULL,
    PARTY_KEY VARCHAR(100) NOT NULL,
    PARTY_ROLE VARCHAR(30) NOT NULL DEFAULT 'BILLING_RECIPIENT',
    CONSENT_SHA256 CHAR(64) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_line_recipient_operation (UUID_OPERATION, UUID_LINE),
    CONSTRAINT chk_line_recipient_role CHECK (PARTY_ROLE = 'BILLING_RECIPIENT'),
    CONSTRAINT fk_line_recipient_line FOREIGN KEY (UUID_LINE)
        REFERENCES commercial_operation_line(UUID_LINE),
    CONSTRAINT fk_line_recipient_operation FOREIGN KEY (UUID_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_line_recipient_party FOREIGN KEY (UUID_OPERATION, PARTY_KEY, PARTY_ROLE)
        REFERENCES commercial_operation_party(UUID_OPERATION, PARTY_KEY, PARTY_ROLE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shared_recipient_payment_request (
    REQUEST_KEY VARCHAR(120) COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
    REQUEST_SHA256 CHAR(64) NOT NULL,
    UUID_OPERATION CHAR(36) NOT NULL,
    UUID_INTENT CHAR(36) NOT NULL,
    DS_ORDER VARCHAR(40) NOT NULL,
    IDPAG BIGINT NOT NULL,
    SOURCE_TYPE VARCHAR(10) NOT NULL,
    RECIPIENT_KEY VARCHAR(100) NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    SNAPSHOT_SHA256 CHAR(64) NOT NULL,
    STATUS VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    UUID_PAYMENT CHAR(36) NULL,
    RESULT_JSON JSON NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    SETTLED_AT DATETIME NULL,
    UNIQUE KEY uq_recipient_request_intent (UUID_INTENT),
    UNIQUE KEY uq_recipient_request_order (DS_ORDER),
    KEY idx_recipient_request_operation (UUID_OPERATION, CREATED_AT),
    KEY idx_recipient_request_family (SOURCE_TYPE, IDPAG, STATUS),
    CONSTRAINT chk_recipient_request_source CHECK (SOURCE_TYPE IN ('PACK', 'GRUP')),
    CONSTRAINT chk_recipient_request_amount CHECK (AMOUNT > 0),
    CONSTRAINT chk_recipient_request_status CHECK (STATUS IN ('PENDING', 'SETTLED')),
    CONSTRAINT fk_recipient_request_operation FOREIGN KEY (UUID_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_recipient_request_intent FOREIGN KEY (UUID_INTENT)
        REFERENCES redsys_payment_intent(UUID_INTENT),
    CONSTRAINT fk_recipient_request_payment FOREIGN KEY (UUID_PAYMENT)
        REFERENCES payment_transaction(UUID_PAYMENT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
