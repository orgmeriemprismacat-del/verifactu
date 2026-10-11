-- SIF_DEV bootstrap part 04 / canonical migrations 31-40. GENERATED.

-- BEGIN 2026_09_27_000027_reconcile_novice_root_refund_states.sql sha256=48f5a98bc4aacaef3b94ae6e2fe441cc08f9d01c306a50fd307070b7008487d8
-- UC-111 / DEC-23:
-- Reconcile the two historical 000025 migrations. Both legitimately added
-- lifecycle states but each redefined the SAME CHECK constraint. After both
-- files run lexicographically, APPROVED_WAITING_REFUND would otherwise be
-- removed by the recovery-closure migration.
--
-- Additive corrective migration: do NOT rewrite either 000025 file because
-- migration hashes may already have been recorded elsewhere.
ALTER TABLE novice_promotion_root_refund_review
    DROP CHECK chk_novice_root_refund_status,
    DROP CHECK chk_novice_root_refund_decision,
    ADD CONSTRAINT chk_novice_root_refund_status CHECK (
        STATUS IN (
            'PENDING_APPROVAL',
            'APPROVED_WAITING_REFUND',
            'REJECTED',
            'CANCELLED',
            'EXECUTED',
            'RECOVERY_RESOLVED'
        )
    ),
    ADD CONSTRAINT chk_novice_root_refund_decision CHECK (
        (
            STATUS = 'PENDING_APPROVAL'
            AND DECIDED_BY IS NULL
            AND DECISION_REASON IS NULL
            AND DECIDED_AT IS NULL
            AND EXECUTED_AT IS NULL
            AND APPROVAL_DECISION_ID IS NULL
            AND APPROVAL_EVIDENCE_REF IS NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS = 'APPROVED_WAITING_REFUND'
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = 'APPROVED_ROOT_REFUND'
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NULL
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVAL_EVIDENCE_REF IS NOT NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS IN ('REJECTED','CANCELLED')
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS = 'EXECUTED'
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = 'APPROVED_ROOT_REFUND'
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NOT NULL
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVAL_EVIDENCE_REF IS NOT NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
            AND RECOVERY_COMPLETED_AT IS NULL
            AND RECOVERY_SUMMARY_JSON IS NULL
        )
        OR (
            STATUS = 'RECOVERY_RESOLVED'
            AND DECIDED_BY IS NOT NULL
            AND DECISION_REASON = 'APPROVED_ROOT_REFUND'
            AND DECIDED_AT IS NOT NULL
            AND EXECUTED_AT IS NOT NULL
            AND APPROVAL_DECISION_ID IS NOT NULL
            AND APPROVAL_EVIDENCE_REF IS NOT NULL
            AND ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
            AND RECOVERY_COMPLETED_AT IS NOT NULL
            AND RECOVERY_SUMMARY_JSON IS NOT NULL
        )
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000027_reconcile_novice_root_refund_states.sql','48f5a98bc4aacaef3b94ae6e2fe441cc08f9d01c306a50fd307070b7008487d8');
-- END 2026_09_27_000027_reconcile_novice_root_refund_states.sql

-- BEGIN 2026_09_29_000009_add_internal_api_replay_guard.sql sha256=418bbcfa93da02feecd1ea8b7b6af785860a450b72a9601652928f9abdf985bc
CREATE TABLE IF NOT EXISTS internal_api_request (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    REQUEST_ID CHAR(36) NOT NULL,
    KEY_ID VARCHAR(80) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLES VARCHAR(500) NOT NULL,
    HTTP_METHOD VARCHAR(12) NOT NULL,
    REQUEST_PATH VARCHAR(255) NOT NULL,
    BODY_HASH CHAR(64) NOT NULL,
    REQUESTED_AT DATETIME NOT NULL,
    RECORDED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_internal_api_request_id (REQUEST_ID),
    KEY idx_internal_api_actor (ACTOR_ID, RECORDED_AT),
    KEY idx_internal_api_recorded (RECORDED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_29_000009_add_internal_api_replay_guard.sql','418bbcfa93da02feecd1ea8b7b6af785860a450b72a9601652928f9abdf985bc');
-- END 2026_09_29_000009_add_internal_api_replay_guard.sql

-- BEGIN 2026_09_29_000009_guard_uc004_inscription_coverage.sql sha256=7112556c76d31a633e7ca5b01b9dfff0471a5283fb77aa0b1063d7f5afac7661
-- UC-004: serialize and persist the inscription origins claimed by
-- invoice-before-payment operations without imposing a global one-invoice-per-
-- inscription rule on every invoice flow.
--
-- A different idempotency key cannot claim the same INSCRIPCIO origin twice
-- through the UC-004 service. The claim is inserted in the same transaction as
-- the fiscal graph, so a conflict rolls the invoice, sequence, chain and queue
-- back together.
--
-- This table is deliberately UC-004-specific. Cross-channel business rules
-- (split payer, USOC, group/entity participation, rectifications, etc.) still
-- require their own coverage classifier and must not be encoded as a global
-- UNIQUE on fact_rels.
--
-- Existing SIF invoices already marked EMESA_ABANS_COBRAMENT are backfilled
-- from their INSCRIPCIO/ORIGIN fact_rels. If historical UC-004 data contains
-- more than one invoice claiming the same inscription, the UNIQUE constraint
-- makes the INSERT fail closed. Reconcile that fiscal conflict explicitly
-- before marking this migration as applied.

CREATE TABLE IF NOT EXISTS invoice_before_payment_coverage (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    SOURCE_TYPE VARCHAR(30) NOT NULL,
    SOURCE_ID BIGINT NOT NULL,
    UUID_FACTURA CHAR(36) NOT NULL,
    IDEMPOTENCY_KEY VARCHAR(100) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invoice_before_payment_source (SOURCE_TYPE, SOURCE_ID),
    KEY idx_invoice_before_payment_uuid (UUID_FACTURA),
    KEY idx_invoice_before_payment_idempotency (IDEMPOTENCY_KEY),
    CONSTRAINT fk_invoice_before_payment_factura
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO invoice_before_payment_coverage (
    SOURCE_TYPE,
    SOURCE_ID,
    UUID_FACTURA,
    IDEMPOTENCY_KEY
)
SELECT
    'INSCRIPCIO',
    fr.SOURCE_ID,
    f.UUID_FACTURA,
    f.IDEMPOTENCY_KEY
FROM factura AS f
INNER JOIN fact_rels AS fr
    ON fr.UUID_FACTURA = f.UUID_FACTURA
WHERE f.EMESA_ABANS_COBRAMENT = 1
  AND fr.SOURCE_TYPE = 'INSCRIPCIO'
  AND fr.RELATION_TYPE = 'ORIGIN'
  AND fr.SOURCE_ID IS NOT NULL;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_29_000009_guard_uc004_inscription_coverage.sql','7112556c76d31a633e7ca5b01b9dfff0471a5283fb77aa0b1063d7f5afac7661');
-- END 2026_09_29_000009_guard_uc004_inscription_coverage.sql

-- BEGIN 2026_09_29_000010_add_aeat_queue_claim_token.sql sha256=fa8ecd949a2b38a9a6946729926855627206f41484aacb1fe12d195d0ac05934
-- UC-009: fencing token for fiscal queue ownership.
-- A recovered/reclaimed job must not be completed by an obsolete worker attempt.
ALTER TABLE fiscal_queue
    ADD COLUMN CLAIM_TOKEN CHAR(36) NULL AFTER LOCKED_AT,
    ADD KEY idx_fiscal_queue_claim (STATUS, CLAIM_TOKEN);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_29_000010_add_aeat_queue_claim_token.sql','fa8ecd949a2b38a9a6946729926855627206f41484aacb1fe12d195d0ac05934');
-- END 2026_09_29_000010_add_aeat_queue_claim_token.sql

-- BEGIN 2026_09_29_000010_add_incident_lifecycle.sql sha256=cd2eb9ecd085b475e64c253b242d45434910fe8d57a95d364f3ab42fff4989e4
ALTER TABLE errors_verifactu
    ADD COLUMN UUID_INCIDENT CHAR(36) NULL AFTER ID,
    ADD COLUMN UUID_PAYMENT CHAR(36) NULL AFTER UUID_FACTURA,
    ADD COLUMN RESOURCE_TYPE VARCHAR(40) NULL AFTER UUID_PAYMENT,
    ADD COLUMN RESOURCE_ID VARCHAR(120) NULL AFTER RESOURCE_TYPE,
    ADD COLUMN SOURCE_TYPE VARCHAR(40) NULL AFTER RESOURCE_ID,
    ADD COLUMN SOURCE_ID VARCHAR(120) NULL AFTER SOURCE_TYPE,
    ADD COLUMN SEVERITY VARCHAR(20) NOT NULL DEFAULT 'MEDIUM' AFTER TIPUS_INCIDENCIA,
    ADD COLUMN ASSIGNED_TO VARCHAR(120) NULL AFTER SEVERITY,
    ADD COLUMN CORRELATION_ID VARCHAR(120) NULL AFTER ASSIGNED_TO,
    ADD COLUMN IDEMPOTENCY_KEY VARCHAR(140) NULL AFTER CORRELATION_ID,
    ADD COLUMN IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NULL AFTER IDEMPOTENCY_KEY,
    ADD COLUMN REASON_CODE VARCHAR(80) NULL AFTER IDEMPOTENCY_PAYLOAD_HASH,
    ADD COLUMN RESOLVED_AT DATETIME(6) NULL AFTER DETAILS,
    ADD COLUMN RESOLUTION_NOTES TEXT NULL AFTER RESOLVED_AT,
    ADD COLUMN CLOSURE_CRITERIA TEXT NULL AFTER RESOLUTION_NOTES,
    ADD UNIQUE KEY uq_errors_verifactu_uuid_incident (UUID_INCIDENT),
    ADD UNIQUE KEY uq_errors_verifactu_idempotency (IDEMPOTENCY_KEY),
    ADD KEY idx_errors_verifactu_payment (UUID_PAYMENT),
    ADD KEY idx_errors_verifactu_resource (RESOURCE_TYPE, RESOURCE_ID, ESTAT),
    ADD KEY idx_errors_verifactu_assignee (ASSIGNED_TO, ESTAT),
    ADD KEY idx_errors_verifactu_correlation (CORRELATION_ID, CREATED_AT);

ALTER TABLE sif_incident_action
    ADD COLUMN IDEMPOTENCY_KEY VARCHAR(140) NULL AFTER UUID_ACTION,
    ADD COLUMN PAYLOAD_HASH CHAR(64) NULL AFTER IDEMPOTENCY_KEY,
    ADD UNIQUE KEY uq_sif_incident_action_idempotency (IDEMPOTENCY_KEY);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_29_000010_add_incident_lifecycle.sql','cd2eb9ecd085b475e64c253b242d45434910fe8d57a95d364f3ab42fff4989e4');
-- END 2026_09_29_000010_add_incident_lifecycle.sql

-- BEGIN 2026_09_29_000028_close_derived_application_into_child_balance.sql sha256=e567acd443137ce1b5a189d9133e79e0c35558b13e3c71b43f00e0353fe7a767
-- UC-111: when an APPLIED use of a cancellation-derived promotional balance
-- is itself cancelled and converted into another derived balance, the source
-- application becomes historical. It must not remain an active exposure and
-- it must not restore its parent balance.
--
-- Additive migration; do not rewrite 000013/000017/000020 hashes.
ALTER TABLE novice_promotion_derived_application
    ADD CONSTRAINT chk_novice_derived_application_converted CHECK (
        (STATUS = 'CONVERTED_TO_DERIVED'
            AND CLOSED_AT IS NOT NULL
            AND REASON_CODE = 'CONVERTED_TO_DERIVED')
        OR STATUS <> 'CONVERTED_TO_DERIVED'
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_29_000028_close_derived_application_into_child_balance.sql','e567acd443137ce1b5a189d9133e79e0c35558b13e3c71b43f00e0353fe7a767');
-- END 2026_09_29_000028_close_derived_application_into_child_balance.sql

-- BEGIN 2026_09_30_000029_add_usoc_financing_case.sql sha256=c9fad266444edcfca5b7dd9e436e76bb38593a262b97263ed56e59268892c3e9
CREATE TABLE IF NOT EXISTS usoc_financing_case (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_CASE CHAR(36) NOT NULL UNIQUE,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    UUID_STUDENT_INVOICE CHAR(36) NOT NULL,
    UUID_ENTITY_INVOICE CHAR(36) NULL,
    STUDENT_AMOUNT DECIMAL(12,2) NOT NULL,
    ENTITY_AMOUNT DECIMAL(12,2) NOT NULL,
    STUDENT_PAYMENT_STATUS VARCHAR(30) NOT NULL DEFAULT 'PAID',
    ENTITY_PAYMENT_STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    STATUS VARCHAR(40) NOT NULL DEFAULT 'PENDING_ENTITY_INVOICE',
    CORRELATION_ID VARCHAR(120) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_usoc_case_inscription_payment (ID_INSC, IDPAG),
    UNIQUE KEY uq_usoc_case_student_invoice (UUID_STUDENT_INVOICE),
    UNIQUE KEY uq_usoc_case_entity_invoice (UUID_ENTITY_INVOICE),
    KEY idx_usoc_case_status (STATUS, UPDATED_AT),
    CONSTRAINT fk_usoc_case_student_invoice
        FOREIGN KEY (UUID_STUDENT_INVOICE) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_usoc_case_entity_invoice
        FOREIGN KEY (UUID_ENTITY_INVOICE) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_30_000029_add_usoc_financing_case.sql','c9fad266444edcfca5b7dd9e436e76bb38593a262b97263ed56e59268892c3e9');
-- END 2026_09_30_000029_add_usoc_financing_case.sql

-- BEGIN 2026_09_30_000030_add_enrollment_fund_movement.sql sha256=6c3aaa1231904e00d603650d3b1fcc69a7b2fe96079e53219891d2bab1b375b6
-- RM-011 / UC-015. Quantitative money attribution per enrollment.
-- One external bank movement remains one payment_transaction. This ledger
-- attributes that immutable payment to one or more ID_INSC without creating
-- additional CHARGE rows.

CREATE TABLE IF NOT EXISTS enrollment_fund_movement (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_MOVEMENT CHAR(36) NOT NULL UNIQUE,
    IDEMPOTENCY_KEY VARCHAR(160) NOT NULL UNIQUE,
    MOVEMENT_TYPE VARCHAR(40) NOT NULL,
    ORDRE INT NOT NULL,
    UUID_PAYMENT CHAR(36) NULL,
    UUID_FACTURA CHAR(36) NULL,
    ID_FACTURA_LINIA BIGINT NULL,
    ID_INSC_ORIGEN BIGINT NULL,
    ID_INSC_DESTI BIGINT NULL,
    IMPORT DECIMAL(12,2) NOT NULL,
    CURRENCY CHAR(3) NOT NULL DEFAULT 'EUR',
    UUID_OPERATION CHAR(36) NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    REVERSES_UUID_MOVEMENT CHAR(36) NULL,
    NOTES VARCHAR(255) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    KEY idx_enrollment_fund_payment (UUID_PAYMENT, ORDRE),
    KEY idx_enrollment_fund_invoice (UUID_FACTURA, ORDRE),
    KEY idx_enrollment_fund_line (ID_FACTURA_LINIA),
    KEY idx_enrollment_fund_origin (ID_INSC_ORIGEN, CREATED_AT),
    KEY idx_enrollment_fund_destination (ID_INSC_DESTI, CREATED_AT),
    KEY idx_enrollment_fund_operation (UUID_OPERATION, CREATED_AT),
    KEY idx_enrollment_fund_reversal (REVERSES_UUID_MOVEMENT),

    CONSTRAINT fk_enrollment_fund_payment
        FOREIGN KEY (UUID_PAYMENT) REFERENCES payment_transaction(UUID_PAYMENT),
    CONSTRAINT fk_enrollment_fund_invoice
        FOREIGN KEY (UUID_FACTURA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_enrollment_fund_line
        FOREIGN KEY (ID_FACTURA_LINIA) REFERENCES factura_linia(ID),
    CONSTRAINT fk_enrollment_fund_operation
        FOREIGN KEY (UUID_OPERATION) REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT fk_enrollment_fund_reversal
        FOREIGN KEY (REVERSES_UUID_MOVEMENT) REFERENCES enrollment_fund_movement(UUID_MOVEMENT),

    CONSTRAINT chk_enrollment_fund_amount CHECK (IMPORT > 0),
    CONSTRAINT chk_enrollment_fund_order CHECK (ORDRE > 0),
    CONSTRAINT chk_enrollment_fund_type CHECK (
        MOVEMENT_TYPE IN (
            'EXTERNAL_ALLOCATION',
            'INTERNAL_TRANSFER',
            'REVERSAL',
            'COMPENSATION_ALLOCATION'
        )
    ),
    CONSTRAINT chk_enrollment_fund_parties CHECK (
        (MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
            AND ID_INSC_ORIGEN IS NULL AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL)
        OR
        (MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
            AND ID_INSC_ORIGEN IS NOT NULL AND ID_INSC_DESTI IS NOT NULL
            AND ID_INSC_ORIGEN <> ID_INSC_DESTI)
        OR
        (MOVEMENT_TYPE = 'REVERSAL'
            AND REVERSES_UUID_MOVEMENT IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_30_000030_add_enrollment_fund_movement.sql','6c3aaa1231904e00d603650d3b1fcc69a7b2fe96079e53219891d2bab1b375b6');
-- END 2026_09_30_000030_add_enrollment_fund_movement.sql

-- BEGIN 2026_09_30_000031_add_usoc_validation_decision.sql sha256=7831d2da4ad3c411f3287c6a8159dd99c7e56da3eb4b2e8b5ec7608285a19e07
CREATE TABLE IF NOT EXISTS usoc_validation_decision (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_DECISION CHAR(36) NOT NULL UNIQUE,
    REQUEST_ID VARCHAR(120) NOT NULL UNIQUE,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    ID_INSC BIGINT NOT NULL,
    DESIRED_VALID_DESC TINYINT NOT NULL,
    STATE VARCHAR(30) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLES VARCHAR(255) NULL,
    LEGACY_BEFORE_VALID_DESC TINYINT NOT NULL,
    LEGACY_AFTER_VALID_DESC TINYINT NULL,
    LEGACY_STATE_HASH CHAR(64) NULL,
    REQUESTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    COMMITTED_AT DATETIME(6) NULL,
    LAST_RECONCILED_AT DATETIME(6) NULL,
    REVIEW_REASON VARCHAR(255) NULL,
    KEY idx_usoc_validation_inscription (ID_INSC, REQUESTED_AT),
    KEY idx_usoc_validation_state (STATE, REQUESTED_AT),
    CONSTRAINT chk_usoc_validation_desired CHECK (DESIRED_VALID_DESC IN (1, 2)),
    CONSTRAINT chk_usoc_validation_state CHECK (STATE IN ('REQUESTED', 'COMMITTED', 'REVIEW_REQUIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_30_000031_add_usoc_validation_decision.sql','7831d2da4ad3c411f3287c6a8159dd99c7e56da3eb4b2e8b5ec7608285a19e07');
-- END 2026_09_30_000031_add_usoc_validation_decision.sql

-- BEGIN 2026_09_30_000031_harden_novice_evidence_storage.sql sha256=2aa2dd9a748f1cc0caba1fb1d1d47d4144f3a7a236670a6305a9ef127f1dff34
-- UC-111 / A111-02: auditable private storage lifecycle for documentary
-- evidence. Existing evidence rows, if any, are deliberately classified as
-- LEGACY_UNVERIFIED until an explicit reconciliation proves the referenced
-- object exists in approved private storage.
--
-- Renumbered from the stale PR #32 migration 000029 because current main
-- already contains 000029 (USOC) and 000030 (enrollment fund movement).
-- No public URL or original filename is persisted by this migration.
ALTER TABLE discount_evidence
    ADD COLUMN STORAGE_STATUS VARCHAR(30) NOT NULL DEFAULT 'LEGACY_UNVERIFIED',
    ADD COLUMN UPLOAD_IDEMPOTENCY_KEY VARCHAR(140) NULL,
    ADD COLUMN ORIGINAL_NAME_HASH CHAR(64) NULL,
    ADD COLUMN STORED_AT DATETIME NULL,
    ADD COLUMN STORAGE_FAILED_AT DATETIME NULL,
    ADD COLUMN LAST_STORAGE_ERROR_CODE VARCHAR(80) NULL,
    ADD UNIQUE KEY uq_discount_evidence_upload_idempotency (UPLOAD_IDEMPOTENCY_KEY),
    ADD KEY idx_discount_evidence_storage_status
        (UUID_VALIDATION, STORAGE_STATUS, CREATED_AT),
    ADD CONSTRAINT chk_discount_evidence_storage_status CHECK (
        STORAGE_STATUS IN (
            'LEGACY_UNVERIFIED',
            'PREPARED',
            'READY',
            'FAILED',
            'DELETED'
        )
    ),
    ADD CONSTRAINT chk_discount_evidence_storage_dates CHECK (
        (STORAGE_STATUS = 'PREPARED'
            AND STORED_AT IS NULL AND DELETED_AT IS NULL)
        OR (STORAGE_STATUS = 'READY'
            AND STORED_AT IS NOT NULL AND DELETED_AT IS NULL)
        OR (STORAGE_STATUS = 'FAILED'
            AND STORED_AT IS NULL
            AND STORAGE_FAILED_AT IS NOT NULL
            AND LAST_STORAGE_ERROR_CODE IS NOT NULL)
        OR (STORAGE_STATUS = 'DELETED'
            AND DELETED_AT IS NOT NULL
            AND DELETION_PROOF_HASH IS NOT NULL)
        OR STORAGE_STATUS = 'LEGACY_UNVERIFIED'
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_30_000031_harden_novice_evidence_storage.sql','2aa2dd9a748f1cc0caba1fb1d1d47d4144f3a7a236670a6305a9ef127f1dff34');
-- END 2026_09_30_000031_harden_novice_evidence_storage.sql
