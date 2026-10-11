-- SIF_DEV bootstrap part 02 / canonical migrations 11-20. GENERATED.

-- BEGIN 2026_09_23_000008_add_aeat_flow_control.sql sha256=3700728e26108367f1c029104e7c6b417b23c8b623fffec864e72f8d88d18458
-- Persistent flow control for the single-issuer, serial AEAT worker.
CREATE TABLE IF NOT EXISTS aeat_worker_state (
    ID TINYINT NOT NULL PRIMARY KEY,
    NEXT_SEND_AT DATETIME NULL,
    UPDATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_23_000008_add_aeat_flow_control.sql','3700728e26108367f1c029104e7c6b417b23c8b623fffec864e72f8d88d18458');
-- END 2026_09_23_000008_add_aeat_flow_control.sql

-- BEGIN 2026_09_23_000009_add_novice_promotion_code_outbox.sql sha256=510a34d51cb9bae8b0db8a31de71defccfc0c14f7e109e0abab8edd1e1869dd4
-- UC-111. Durable, encrypted one-code-per-right delivery outbox.
-- Codes are random, not derived from a person's identity or invoice number.
-- Only CODE_HASH is used at redemption. TOKEN_CIPHERTEXT must never be
-- returned by a public API, placed in logs or copied to analytical exports.
-- Keep wrapping keys outside Git/repository and rotate after exposure.

CREATE TABLE IF NOT EXISTS novice_promotion_code_outbox (
    UUID_ENTITLEMENT CHAR(36) NOT NULL PRIMARY KEY,
    TOKEN_NONCE VARBINARY(12) NOT NULL,
    TOKEN_TAG VARBINARY(16) NOT NULL,
    TOKEN_CIPHERTEXT VARBINARY(512) NOT NULL,
    WRAP_KEY_VERSION VARCHAR(30) NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PREPARED',
    ATTEMPTS INT NOT NULL DEFAULT 0,
    SENT_AT DATETIME NULL,
    LAST_ERROR_CODE VARCHAR(80) NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UPDATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_novice_code_entitlement
        FOREIGN KEY (UUID_ENTITLEMENT) REFERENCES commercial_entitlement(UUID_ENTITLEMENT),
    CONSTRAINT chk_novice_code_status
        CHECK (STATUS IN ('PREPARED', 'SENDING', 'SENT', 'FAILED')),
    CONSTRAINT chk_novice_code_attempts CHECK (ATTEMPTS >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_23_000009_add_novice_promotion_code_outbox.sql','510a34d51cb9bae8b0db8a31de71defccfc0c14f7e109e0abab8edd1e1869dd4');
-- END 2026_09_23_000009_add_novice_promotion_code_outbox.sql

-- BEGIN 2026_09_23_000010_add_novice_promotion_delivery_attempt.sql sha256=a133bfebe0b1e76d82a4dbd17db7ee125f9faf1edea73d755bc941a40089d485
-- UC-111: additive delivery readiness and claim tracking.
-- IMPORTANT: no code here verifies email ownership. The verified-recipient
-- record MUST be written solely by a separate authenticated confirmation
-- workflow that records evidence of control of the delivery address.
-- Do not prefill it from an enrollment form or the Redsys callback.

CREATE TABLE IF NOT EXISTS novice_promotion_verified_recipient (
    UUID_ENTITLEMENT CHAR(36) NOT NULL PRIMARY KEY,
    EMAIL VARCHAR(180) NOT NULL,
    VERIFIED_AT DATETIME NOT NULL,
    VERIFICATION_REF VARCHAR(140) NOT NULL UNIQUE,
    RECORDED_BY VARCHAR(100) NOT NULL,
    CONSTRAINT fk_novice_verified_recipient_right
        FOREIGN KEY (UUID_ENTITLEMENT) REFERENCES commercial_entitlement(UUID_ENTITLEMENT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE novice_promotion_code_outbox
    ADD COLUMN CLAIM_ID CHAR(36) NULL,
    ADD COLUMN CLAIMED_AT DATETIME NULL,
    ADD COLUMN NEXT_ATTEMPT_AT DATETIME NULL,
    ADD KEY idx_novice_code_delivery (STATUS, NEXT_ATTEMPT_AT, CLAIMED_AT);

-- Migrations remain append-only. The existing encrypted token and CODE_HASH
-- MUST NOT be replaced when reclaiming a timed-out delivery attempt.

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_23_000010_add_novice_promotion_delivery_attempt.sql','a133bfebe0b1e76d82a4dbd17db7ee125f9faf1edea73d755bc941a40089d485');
-- END 2026_09_23_000010_add_novice_promotion_delivery_attempt.sql

-- BEGIN 2026_09_23_000011_add_novice_promotion_email_challenge.sql sha256=77a71d851868b6a9476631e6aecc92b9fdc85d72dc92e6df54171194053c7156
-- UC-111: authenticated account + proof of control of the recipient email.
-- The confirmation secret is NOT the promotional code and must never be stored
-- as plaintext. The future mail transport must be trusted and private.
CREATE TABLE IF NOT EXISTS novice_promotion_email_challenge (
    UUID_CHALLENGE CHAR(36) NOT NULL PRIMARY KEY,
    UUID_ENTITLEMENT CHAR(36) NOT NULL,
    HOLDER_PARTY_KEY VARCHAR(100) NOT NULL,
    EMAIL VARCHAR(180) NOT NULL,
    TOKEN_HASH CHAR(64) NOT NULL UNIQUE,
    CREATED_AT DATETIME NOT NULL,
    EXPIRES_AT DATETIME NOT NULL,
    SENT_AT DATETIME NULL,
    CONSUMED_AT DATETIME NULL,
    INVALIDATED_AT DATETIME NULL,
    FAILED_ATTEMPTS INT NOT NULL DEFAULT 0,
    KEY idx_novice_email_challenge_right (UUID_ENTITLEMENT, CREATED_AT),
    CONSTRAINT fk_novice_email_challenge_right
        FOREIGN KEY (UUID_ENTITLEMENT) REFERENCES commercial_entitlement(UUID_ENTITLEMENT),
    CONSTRAINT chk_novice_email_challenge_attempts
        CHECK (FAILED_ATTEMPTS >= 0 AND FAILED_ATTEMPTS <= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_23_000011_add_novice_promotion_email_challenge.sql','77a71d851868b6a9476631e6aecc92b9fdc85d72dc92e6df54171194053c7156');
-- END 2026_09_23_000011_add_novice_promotion_email_challenge.sql

-- BEGIN 2026_09_25_000012_add_novice_promotion_application.sql sha256=6c58b651bfe1c0769dbe3c3871b8063825baf187123873d3d95a0bcf3a3ddc07
-- UC-111: a single novice promotion can fund MANY later course enrollments.
-- This ledger is a commercial discount, NOT credit_balance, CHARGE or
-- payment_allocation. A RESERVED application is already deducted from the
-- spendable AVAILABLE_AMOUNT to exclude concurrent overspending.
--
-- Destination operations and invoice issuance are managed by the existing
-- pricing/fiscal workflow; this migration never changes issued invoices.
CREATE TABLE IF NOT EXISTS novice_promotion_application (
    UUID_APPLICATION CHAR(36) NOT NULL PRIMARY KEY,
    UUID_ENTITLEMENT CHAR(36) NOT NULL,
    UUID_DESTINATION_OPERATION CHAR(36) NOT NULL,
    UUID_DESTINATION_FACTURA CHAR(36) NULL,
    IDEMPOTENCY_KEY VARCHAR(140) NOT NULL,
    REQUEST_FINGERPRINT CHAR(64) NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    DESTINATION_ORDINARY_NET_AMOUNT DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(30) NOT NULL,
    RESERVED_AT DATETIME NOT NULL,
    RESERVATION_EXPIRES_AT DATETIME NOT NULL,
    APPLIED_AT DATETIME NULL,
    RELEASED_AT DATETIME NULL,
    REVERSED_AT DATETIME NULL,
    REASON_CODE VARCHAR(80) NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UPDATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_novice_application_idempotency (IDEMPOTENCY_KEY),
    UNIQUE KEY uq_novice_application_destination (UUID_DESTINATION_OPERATION),
    KEY idx_novice_application_right_state (UUID_ENTITLEMENT, STATUS, RESERVATION_EXPIRES_AT),
    KEY idx_novice_application_destination_invoice (UUID_DESTINATION_FACTURA),
    CONSTRAINT fk_novice_application_right
        FOREIGN KEY (UUID_ENTITLEMENT) REFERENCES novice_promotion_grant(UUID_ENTITLEMENT),
    CONSTRAINT fk_novice_application_destination
        FOREIGN KEY (UUID_DESTINATION_OPERATION) REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_novice_application_invoice
        FOREIGN KEY (UUID_DESTINATION_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_novice_application_positive CHECK (AMOUNT > 0),
    CONSTRAINT chk_novice_application_status CHECK (
        STATUS IN ('RESERVED','APPLIED','RELEASED','REVERSED')
    ),
    CONSTRAINT chk_novice_application_reservation_dates CHECK (
        RESERVATION_EXPIRES_AT > RESERVED_AT
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_25_000012_add_novice_promotion_application.sql','6c58b651bfe1c0769dbe3c3871b8063825baf187123873d3d95a0bcf3a3ddc07');
-- END 2026_09_25_000012_add_novice_promotion_application.sql

-- BEGIN 2026_09_25_000013_add_novice_promotion_lineage.sql sha256=6afbb36a9e4753d69f0083e33f328baef1831cd6143a52929171b2deae147eb2
-- UC-111: provenance of a NOVICE promotional amount after a destination
-- course is rectified/cancelled and creates a DISTINCT cancellation right.
--
-- This is an additive TRACE model, NOT an instruction to issue rectificative
-- invoices, bank refunds, tax movements or commercial credit balances.
-- The fiscal workflow must first validate/store its real rectificative.
-- Do NOT automatically extend the expiry of the original novice grant.

CREATE TABLE IF NOT EXISTS novice_promotion_derived_balance (
    UUID_DERIVED_BALANCE CHAR(36) NOT NULL PRIMARY KEY,
    ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL,
    PARENT_UUID_DERIVED_BALANCE CHAR(36) NULL,
    SOURCE_UUID_APPLICATION CHAR(36) NULL,
    SOURCE_UUID_DERIVED_APPLICATION CHAR(36) NULL,
    UUID_DESTINATION_OPERATION CHAR(36) NOT NULL,
    UUID_RECTIFICATIVE_FACTURA CHAR(36) NOT NULL,
    HOLDER_PARTY_KEY VARCHAR(100) NOT NULL,
    PROMOTIONAL_ORIGIN_AMOUNT DECIMAL(12,2) NOT NULL,
    AVAILABLE_PROMOTIONAL_AMOUNT DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING_FISCAL_REVIEW',
    ISSUED_AT DATETIME NULL,
    EXPIRES_AT DATETIME NULL,
    CANCELLED_AT DATETIME NULL,
    CANCELLATION_REASON VARCHAR(80) NULL,
    POLICY_SNAPSHOT_JSON JSON NOT NULL,
    IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_novice_derived_original_application (SOURCE_UUID_APPLICATION),
    UNIQUE KEY uq_novice_derived_child_application (SOURCE_UUID_DERIVED_APPLICATION),
    KEY idx_novice_derived_root (ROOT_UUID_ENTITLEMENT, STATUS),
    KEY idx_novice_derived_parent (PARENT_UUID_DERIVED_BALANCE),
    CONSTRAINT fk_novice_derived_root
        FOREIGN KEY (ROOT_UUID_ENTITLEMENT)
        REFERENCES novice_promotion_grant(UUID_ENTITLEMENT),
    CONSTRAINT fk_novice_derived_parent
        FOREIGN KEY (PARENT_UUID_DERIVED_BALANCE)
        REFERENCES novice_promotion_derived_balance(UUID_DERIVED_BALANCE),
    CONSTRAINT fk_novice_derived_source_application
        FOREIGN KEY (SOURCE_UUID_APPLICATION)
        REFERENCES novice_promotion_application(UUID_APPLICATION),
    CONSTRAINT fk_novice_derived_operation
        FOREIGN KEY (UUID_DESTINATION_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_novice_derived_rectificative
        FOREIGN KEY (UUID_RECTIFICATIVE_FACTURA)
        REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_novice_derived_amounts CHECK (
        PROMOTIONAL_ORIGIN_AMOUNT > 0
        AND AVAILABLE_PROMOTIONAL_AMOUNT >= 0
        AND AVAILABLE_PROMOTIONAL_AMOUNT <= PROMOTIONAL_ORIGIN_AMOUNT
    ),
    CONSTRAINT chk_novice_derived_source CHECK (
        (SOURCE_UUID_APPLICATION IS NOT NULL AND SOURCE_UUID_DERIVED_APPLICATION IS NULL
            AND PARENT_UUID_DERIVED_BALANCE IS NULL)
        OR (SOURCE_UUID_APPLICATION IS NULL AND SOURCE_UUID_DERIVED_APPLICATION IS NOT NULL
            AND PARENT_UUID_DERIVED_BALANCE IS NOT NULL)
    ),
    CONSTRAINT chk_novice_derived_status CHECK (
        STATUS IN ('PENDING_FISCAL_REVIEW','ACTIVE','CANCELLED','EXPIRED')
    ),
    CONSTRAINT chk_novice_derived_dates CHECK (
        (STATUS = 'PENDING_FISCAL_REVIEW' AND ISSUED_AT IS NULL AND EXPIRES_AT IS NULL)
        OR (STATUS <> 'PENDING_FISCAL_REVIEW' AND ISSUED_AT IS NOT NULL
            AND EXPIRES_AT IS NOT NULL AND EXPIRES_AT > ISSUED_AT)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Explicit provenance for EVERY later spending of a derived right. A
-- parent balance is debited at reservation, not again on confirmation.
-- Rectified child applications remain in the historical ledger, but are
-- excluded from the ACTIVE exposure of the root.
CREATE TABLE IF NOT EXISTS novice_promotion_derived_application (
    UUID_DERIVED_APPLICATION CHAR(36) NOT NULL PRIMARY KEY,
    UUID_DERIVED_BALANCE CHAR(36) NOT NULL,
    ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL,
    UUID_DESTINATION_OPERATION CHAR(36) NOT NULL,
    UUID_DESTINATION_FACTURA CHAR(36) NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(30) NOT NULL,
    RESERVED_AT DATETIME NOT NULL,
    APPLIED_AT DATETIME NULL,
    CLOSED_AT DATETIME NULL,
    IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE,
    UNIQUE KEY uq_novice_derived_dest (UUID_DESTINATION_OPERATION),
    KEY idx_novice_derived_application_root (ROOT_UUID_ENTITLEMENT, STATUS),
    CONSTRAINT fk_novice_derived_application_balance
        FOREIGN KEY (UUID_DERIVED_BALANCE)
        REFERENCES novice_promotion_derived_balance(UUID_DERIVED_BALANCE),
    CONSTRAINT fk_novice_derived_application_root
        FOREIGN KEY (ROOT_UUID_ENTITLEMENT)
        REFERENCES novice_promotion_grant(UUID_ENTITLEMENT),
    CONSTRAINT fk_novice_derived_application_operation
        FOREIGN KEY (UUID_DESTINATION_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_novice_derived_application_invoice
        FOREIGN KEY (UUID_DESTINATION_FACTURA)
        REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_novice_derived_application_amount CHECK (AMOUNT > 0),
    CONSTRAINT chk_novice_derived_application_status CHECK (
        STATUS IN ('RESERVED','APPLIED','TRANSFERRED','CONVERTED_TO_DERIVED',
                   'RELEASED','CANCELLED')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE novice_promotion_derived_balance
    ADD CONSTRAINT fk_novice_derived_source_child
        FOREIGN KEY (SOURCE_UUID_DERIVED_APPLICATION)
        REFERENCES novice_promotion_derived_application(UUID_DERIVED_APPLICATION);

-- A course CHANGE is a MOVE of attribution, not a new consumption.
-- Its fiscal transaction must exist before the transfer is confirmed.
CREATE TABLE IF NOT EXISTS novice_promotion_application_transfer (
    UUID_TRANSFER CHAR(36) NOT NULL PRIMARY KEY,
    ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL,
    UUID_ORIGINAL_APPLICATION CHAR(36) NULL,
    UUID_DERIVED_APPLICATION CHAR(36) NULL,
    PREVIOUS_UUID_TRANSFER CHAR(36) NULL,
    FROM_UUID_OPERATION CHAR(36) NOT NULL,
    TO_UUID_OPERATION CHAR(36) NOT NULL,
    UUID_RECTIFICATIVE_FACTURA CHAR(36) NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING_FISCAL_REVIEW',
    IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONFIRMED_AT DATETIME NULL,
    UNIQUE KEY uq_novice_transfer_original (UUID_ORIGINAL_APPLICATION),
    UNIQUE KEY uq_novice_transfer_derived (UUID_DERIVED_APPLICATION),
    UNIQUE KEY uq_novice_transfer_previous (PREVIOUS_UUID_TRANSFER),
    KEY idx_novice_transfer_root (ROOT_UUID_ENTITLEMENT, STATUS),
    CONSTRAINT fk_novice_transfer_root
        FOREIGN KEY (ROOT_UUID_ENTITLEMENT) REFERENCES novice_promotion_grant(UUID_ENTITLEMENT),
    CONSTRAINT fk_novice_transfer_original
        FOREIGN KEY (UUID_ORIGINAL_APPLICATION) REFERENCES novice_promotion_application(UUID_APPLICATION),
    CONSTRAINT fk_novice_transfer_derived
        FOREIGN KEY (UUID_DERIVED_APPLICATION) REFERENCES novice_promotion_derived_application(UUID_DERIVED_APPLICATION),
    CONSTRAINT fk_novice_transfer_previous
        FOREIGN KEY (PREVIOUS_UUID_TRANSFER) REFERENCES novice_promotion_application_transfer(UUID_TRANSFER),
    CONSTRAINT fk_novice_transfer_from
        FOREIGN KEY (FROM_UUID_OPERATION) REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_novice_transfer_to
        FOREIGN KEY (TO_UUID_OPERATION) REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_novice_transfer_rectificative
        FOREIGN KEY (UUID_RECTIFICATIVE_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT chk_novice_transfer_amount CHECK (AMOUNT > 0),
    CONSTRAINT chk_novice_transfer_different_dest CHECK (FROM_UUID_OPERATION <> TO_UUID_OPERATION),
    CONSTRAINT chk_novice_transfer_source CHECK (
        (PREVIOUS_UUID_TRANSFER IS NULL AND (
            (UUID_ORIGINAL_APPLICATION IS NOT NULL AND UUID_DERIVED_APPLICATION IS NULL)
            OR (UUID_ORIGINAL_APPLICATION IS NULL AND UUID_DERIVED_APPLICATION IS NOT NULL)
        ))
        OR (PREVIOUS_UUID_TRANSFER IS NOT NULL
            AND PREVIOUS_UUID_TRANSFER <> UUID_TRANSFER
            AND UUID_ORIGINAL_APPLICATION IS NULL AND UUID_DERIVED_APPLICATION IS NULL)
    ),
    CONSTRAINT chk_novice_transfer_status CHECK (
        STATUS IN ('PENDING_FISCAL_REVIEW','CONFIRMED','CANCELLED')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_25_000013_add_novice_promotion_lineage.sql','6afbb36a9e4753d69f0083e33f328baef1831cd6143a52929171b2deae147eb2');
-- END 2026_09_25_000013_add_novice_promotion_lineage.sql

-- BEGIN 2026_09_25_000014_add_novice_promotion_transfer_review_evidence.sql sha256=3afe4ac05d38d42f6912d38d41c139ef47a19d13ff204893d9265e8acf77749e
-- UC-111: preserve the authenticated operator and commercial approval
-- evidence reference on the pre-confirmation transfer review.
-- Nullable on migration so already pending draft rows remain readable; the
-- new stage service requires both fields to be non-empty on every new row.
ALTER TABLE novice_promotion_application_transfer
    ADD COLUMN REVIEW_ACTOR_ID VARCHAR(100) NULL,
    ADD COLUMN POLICY_EVIDENCE_REF VARCHAR(140) NULL;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_25_000014_add_novice_promotion_transfer_review_evidence.sql','3afe4ac05d38d42f6912d38d41c139ef47a19d13ff204893d9265e8acf77749e');
-- END 2026_09_25_000014_add_novice_promotion_transfer_review_evidence.sql

-- BEGIN 2026_09_25_000015_reject_pending_novice_derived_review.sql sha256=ee153c1915308f9950559759917da36e722bb382499278959dd70d893e5c02c2
-- UC-111: denying a proposed cancellation must NOT require fake ISSUED_AT,
-- EXPIRES_AT or a spendable derived balance. Additive corrective migration:
-- do not change a migration file that may already have a recorded hash.
--
-- PENDING_FISCAL_REVIEW/REJECTED = NOT ISSUED and cannot be spent.
-- ACTIVE/CANCELLED/EXPIRED = a right that was actually issued.
ALTER TABLE novice_promotion_derived_balance
    DROP CHECK chk_novice_derived_status,
    DROP CHECK chk_novice_derived_dates,
    ADD CONSTRAINT chk_novice_derived_status CHECK (
        STATUS IN ('PENDING_FISCAL_REVIEW','REJECTED','ACTIVE','CANCELLED','EXPIRED')
    ),
    ADD CONSTRAINT chk_novice_derived_dates CHECK (
        (STATUS IN ('PENDING_FISCAL_REVIEW','REJECTED')
            AND ISSUED_AT IS NULL AND EXPIRES_AT IS NULL
            AND AVAILABLE_PROMOTIONAL_AMOUNT = 0)
        OR (STATUS IN ('ACTIVE','CANCELLED','EXPIRED')
            AND ISSUED_AT IS NOT NULL AND EXPIRES_AT IS NOT NULL
            AND EXPIRES_AT > ISSUED_AT)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_25_000015_reject_pending_novice_derived_review.sql','ee153c1915308f9950559759917da36e722bb382499278959dd70d893e5c02c2');
-- END 2026_09_25_000015_reject_pending_novice_derived_review.sql

-- BEGIN 2026_09_25_000016_confirm_novice_promotion_course_transfer.sql sha256=18122992dd1798c68012a56dbd1fe43b0aa6e84a4cd89589189887318265d29c
-- UC-111: an approved transfer is attribution of PREVIOUSLY consumed promotion,
-- not a new debit/grant/application or a new bank payment. Record the
-- replacement final invoice and its already settled amount for audit.
-- Pending reviews remain unissued and cannot be treated as confirmed.
ALTER TABLE novice_promotion_application_transfer
    ADD COLUMN UUID_DESTINATION_FACTURA CHAR(36) NULL,
    ADD COLUMN FINAL_NET_AMOUNT DECIMAL(12,2) NULL,
    ADD COLUMN ORDINARY_NET_BEFORE_PROMOTION DECIMAL(12,2) NULL,
    ADD COLUMN APPROVAL_DECISION_ID VARCHAR(100) NULL,
    ADD COLUMN APPROVED_BY VARCHAR(100) NULL,
    ADD COLUMN APPROVED_AT DATETIME NULL,
    ADD UNIQUE KEY uq_novice_transfer_destination (TO_UUID_OPERATION),
    ADD UNIQUE KEY uq_novice_transfer_final_decision (APPROVAL_DECISION_ID),
    ADD CONSTRAINT fk_novice_transfer_destination_invoice
        FOREIGN KEY (UUID_DESTINATION_FACTURA) REFERENCES factura(UUID_FACTURA),
    ADD CONSTRAINT chk_novice_transfer_confirmation_evidence CHECK (
        (STATUS <> 'CONFIRMED')
        OR (CONFIRMED_AT IS NOT NULL
            AND UUID_DESTINATION_FACTURA IS NOT NULL
            AND FINAL_NET_AMOUNT IS NOT NULL AND FINAL_NET_AMOUNT >= 0
            AND ORDINARY_NET_BEFORE_PROMOTION IS NOT NULL
            AND ORDINARY_NET_BEFORE_PROMOTION >= AMOUNT
            AND FINAL_NET_AMOUNT = ORDINARY_NET_BEFORE_PROMOTION - AMOUNT
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVED_BY IS NOT NULL AND APPROVED_AT IS NOT NULL)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_25_000016_confirm_novice_promotion_course_transfer.sql','18122992dd1798c68012a56dbd1fe43b0aa6e84a4cd89589189887318265d29c');
-- END 2026_09_25_000016_confirm_novice_promotion_course_transfer.sql

-- BEGIN 2026_09_26_000017_harden_novice_derived_application_redemption.sql sha256=8b1cf6c92cf1f94b7c0291423c55716175e18bd65e02920f9123234afac7bd1e
-- UC-111 / DEC-23: make every use of a cancellation-derived promotional
-- balance independently reservable, idempotent and auditable.
--
-- The derived balance is COMMERCIAL PROMOTIONAL value, never prepaid cash.
-- RESERVED already debits AVAILABLE_PROMOTIONAL_AMOUNT so concurrent checkouts
-- cannot spend the same value twice. APPLIED must not debit it a second time.
ALTER TABLE novice_promotion_derived_application
    ADD COLUMN REQUEST_FINGERPRINT CHAR(64) NULL,
    ADD COLUMN DESTINATION_ORDINARY_NET_AMOUNT DECIMAL(12,2) NULL,
    ADD COLUMN RESERVATION_EXPIRES_AT DATETIME NULL,
    ADD COLUMN RELEASED_AT DATETIME NULL,
    ADD COLUMN REASON_CODE VARCHAR(80) NULL,
    ADD CONSTRAINT chk_novice_derived_application_reservation CHECK (
        (STATUS = 'RESERVED'
            AND REQUEST_FINGERPRINT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT >= AMOUNT
            AND RESERVATION_EXPIRES_AT IS NOT NULL
            AND RESERVATION_EXPIRES_AT > RESERVED_AT
            AND APPLIED_AT IS NULL AND RELEASED_AT IS NULL)
        OR STATUS <> 'RESERVED'
    ),
    ADD CONSTRAINT chk_novice_derived_application_applied CHECK (
        (STATUS = 'APPLIED'
            AND UUID_DESTINATION_FACTURA IS NOT NULL
            AND APPLIED_AT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT IS NOT NULL
            AND DESTINATION_ORDINARY_NET_AMOUNT >= AMOUNT)
        OR STATUS <> 'APPLIED'
    ),
    ADD CONSTRAINT chk_novice_derived_application_released CHECK (
        (STATUS = 'RELEASED' AND RELEASED_AT IS NOT NULL AND REASON_CODE IS NOT NULL)
        OR STATUS <> 'RELEASED'
    );

CREATE INDEX idx_novice_derived_application_expiry
    ON novice_promotion_derived_application (STATUS, RESERVATION_EXPIRES_AT);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_26_000017_harden_novice_derived_application_redemption.sql','8b1cf6c92cf1f94b7c0291423c55716175e18bd65e02920f9123234afac7bd1e');
-- END 2026_09_26_000017_harden_novice_derived_application_redemption.sql
