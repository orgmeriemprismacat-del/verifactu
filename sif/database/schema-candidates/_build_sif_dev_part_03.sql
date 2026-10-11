-- SIF_DEV bootstrap part 03 / canonical migrations 21-30. GENERATED.

-- BEGIN 2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql sha256=530ef2f3e4258f24521a39abef63bb481903a0c68f36fc23570124db33108e52
-- UC-111 / DEC-18/21/23:
-- A course reached through one or more CONFIRMED transfers may itself be
-- cancelled. Its new cancellation-derived balance must point to the CURRENT
-- transfer, not back to the historical application before the course change.
--
-- Additive migration: preserve historical migration hashes.
ALTER TABLE novice_promotion_derived_balance
    DROP CHECK chk_novice_derived_source,
    ADD COLUMN SOURCE_UUID_TRANSFER CHAR(36) NULL AFTER SOURCE_UUID_DERIVED_APPLICATION,
    ADD UNIQUE KEY uq_novice_derived_source_transfer (SOURCE_UUID_TRANSFER),
    ADD CONSTRAINT fk_novice_derived_source_transfer
        FOREIGN KEY (SOURCE_UUID_TRANSFER)
        REFERENCES novice_promotion_application_transfer(UUID_TRANSFER),
    ADD CONSTRAINT chk_novice_derived_source CHECK (
        (
            SOURCE_UUID_APPLICATION IS NOT NULL
            AND SOURCE_UUID_DERIVED_APPLICATION IS NULL
            AND SOURCE_UUID_TRANSFER IS NULL
            AND PARENT_UUID_DERIVED_BALANCE IS NULL
        )
        OR (
            SOURCE_UUID_APPLICATION IS NULL
            AND SOURCE_UUID_DERIVED_APPLICATION IS NOT NULL
            AND SOURCE_UUID_TRANSFER IS NULL
            AND PARENT_UUID_DERIVED_BALANCE IS NOT NULL
        )
        OR (
            SOURCE_UUID_APPLICATION IS NULL
            AND SOURCE_UUID_DERIVED_APPLICATION IS NULL
            AND SOURCE_UUID_TRANSFER IS NOT NULL
        )
    );

CREATE INDEX idx_novice_derived_source_transfer
    ON novice_promotion_derived_balance (SOURCE_UUID_TRANSFER, STATUS);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql','530ef2f3e4258f24521a39abef63bb481903a0c68f36fc23570124db33108e52');
-- END 2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql

-- BEGIN 2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql sha256=10875a85ee054def7f4c1f2b587fdfc8ee5013143f8bf2aa9ee4a5f77139e8b4
-- UC-111: when the CURRENT course represented by a CONFIRMED transfer is
-- later cancelled and converted into a new derived cancellation balance,
-- preserve why/when that transfer ceased to be the active application.
--
-- CANCELLED + CLOSE_REASON=CONVERTED_TO_DERIVED is historical provenance,
-- NOT a refund of the original JASOM and NOT restoration of its balance.
ALTER TABLE novice_promotion_application_transfer
    ADD COLUMN CLOSED_AT DATETIME NULL,
    ADD COLUMN CLOSE_REASON VARCHAR(80) NULL,
    ADD CONSTRAINT chk_novice_transfer_closed_state CHECK (
        (STATUS = 'CANCELLED' AND CLOSED_AT IS NOT NULL AND CLOSE_REASON IS NOT NULL)
        OR STATUS <> 'CANCELLED'
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql','10875a85ee054def7f4c1f2b587fdfc8ee5013143f8bf2aa9ee4a5f77139e8b4');
-- END 2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql

-- BEGIN 2026_09_27_000020_harden_successive_novice_transfer_sources.sql sha256=a43a01627ba860c9e7b57074b47e7fc717ae06454fb5f3737111d8d5d606f784
-- UC-111 / DEC-18:
-- When an APPLIED derived-balance use is moved to another course, it becomes
-- historical TRANSFERRED evidence. It must not remain an active exposure in
-- root-refund planning and it must never restore the parent derived balance.
ALTER TABLE novice_promotion_derived_application
    ADD CONSTRAINT chk_novice_derived_application_transferred CHECK (
        (STATUS = 'TRANSFERRED'
            AND CLOSED_AT IS NOT NULL
            AND REASON_CODE = 'TRANSFERRED_TO_COURSE')
        OR STATUS <> 'TRANSFERRED'
    );

-- A successive transfer closes its predecessor transfer as historical
-- CANCELLED/TRANSFERRED_TO_COURSE. The current exposure is the child transfer,
-- never both predecessor and child.
CREATE INDEX idx_novice_transfer_previous_status
    ON novice_promotion_application_transfer (PREVIOUS_UUID_TRANSFER, STATUS);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000020_harden_successive_novice_transfer_sources.sql','a43a01627ba860c9e7b57074b47e7fc717ae06454fb5f3737111d8d5d606f784');
-- END 2026_09_27_000020_harden_successive_novice_transfer_sources.sql

-- BEGIN 2026_09_27_000021_add_novice_root_refund_review.sql sha256=1ae4c0de36cdefc291c1dc3b81e28cee939de2f71e0fc31cb9a3dd888364b362
-- UC-111 / DEC-23: persistent review of the commercial consequences of
-- returning the original JASOM after novice promotion value has been issued.
--
-- This table does NOT issue a bank REFUND, debt CHARGE, invoice or credit.
-- While STATUS=PENDING_APPROVAL, commercial_entitlement.STATUS is frozen as
-- REFUND_REVIEW by the service so existing UC-111 spend/transfer services
-- (which require ACTIVE) fail closed.
CREATE TABLE IF NOT EXISTS novice_promotion_root_refund_review (
    UUID_REVIEW CHAR(36) NOT NULL PRIMARY KEY,
    ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL,
    HOLDER_PARTY_KEY VARCHAR(100) NOT NULL,
    ORIGIN_UUID_OPERATION CHAR(36) NOT NULL,
    PLAN_HASH CHAR(64) NOT NULL,
    PLAN_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL,
    REQUESTED_BY VARCHAR(100) NOT NULL,
    REQUEST_EVIDENCE_REF VARCHAR(140) NOT NULL,
    REQUESTED_AT DATETIME NOT NULL,
    DECIDED_BY VARCHAR(100) NULL,
    DECISION_REASON VARCHAR(80) NULL,
    DECIDED_AT DATETIME NULL,
    EXECUTED_AT DATETIME NULL,
    IDEMPOTENCY_KEY VARCHAR(140) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_novice_root_refund_idempotency (IDEMPOTENCY_KEY),
    KEY idx_novice_root_refund_root_status (ROOT_UUID_ENTITLEMENT, STATUS),
    KEY idx_novice_root_refund_origin (ORIGIN_UUID_OPERATION),
    CONSTRAINT fk_novice_root_refund_root
        FOREIGN KEY (ROOT_UUID_ENTITLEMENT)
        REFERENCES novice_promotion_grant(UUID_ENTITLEMENT),
    CONSTRAINT fk_novice_root_refund_origin
        FOREIGN KEY (ORIGIN_UUID_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT chk_novice_root_refund_status CHECK (
        STATUS IN ('PENDING_APPROVAL','REJECTED','CANCELLED','EXECUTED')
    ),
    CONSTRAINT chk_novice_root_refund_decision CHECK (
        (STATUS = 'PENDING_APPROVAL'
            AND DECIDED_BY IS NULL AND DECISION_REASON IS NULL
            AND DECIDED_AT IS NULL AND EXECUTED_AT IS NULL)
        OR (STATUS IN ('REJECTED','CANCELLED')
            AND DECIDED_BY IS NOT NULL AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL AND EXECUTED_AT IS NULL)
        OR (STATUS = 'EXECUTED'
            AND DECIDED_BY IS NOT NULL AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL AND EXECUTED_AT IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000021_add_novice_root_refund_review.sql','1ae4c0de36cdefc291c1dc3b81e28cee939de2f71e0fc31cb9a3dd888364b362');
-- END 2026_09_27_000021_add_novice_root_refund_review.sql

-- BEGIN 2026_09_27_000022_add_novice_root_refund_recovery_items.sql sha256=299314a97a3905c63feb9edfcdba9f90392d844c20c88cfe621d5cae81bac3dc
-- UC-111 / DEC-23: approved root-JASOM refund commercial consequences.
--
-- Recovery items are AUDIT/WORKFLOW records for promotional value that is
-- still applied to active courses. They are NOT payment_transaction CHARGE,
-- factura, credit_balance or an automatic debt collection.
ALTER TABLE novice_promotion_root_refund_review
    ADD COLUMN APPROVAL_DECISION_ID VARCHAR(100) NULL,
    ADD COLUMN APPROVAL_EVIDENCE_REF VARCHAR(140) NULL,
    ADD UNIQUE KEY uq_novice_root_refund_decision (APPROVAL_DECISION_ID);

CREATE TABLE IF NOT EXISTS novice_promotion_root_refund_recovery (
    UUID_RECOVERY CHAR(36) NOT NULL PRIMARY KEY,
    UUID_REVIEW CHAR(36) NOT NULL,
    ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL,
    LOGICAL_APPLICATION_ID VARCHAR(120) NOT NULL,
    SOURCE_KIND VARCHAR(30) NOT NULL,
    SOURCE_UUID CHAR(36) NOT NULL,
    UUID_DESTINATION_OPERATION CHAR(36) NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING_RECOVERY',
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    RESOLVED_AT DATETIME NULL,
    RESOLUTION_CODE VARCHAR(80) NULL,
    UNIQUE KEY uq_novice_root_refund_recovery_item
        (UUID_REVIEW, LOGICAL_APPLICATION_ID),
    KEY idx_novice_root_refund_recovery_root
        (ROOT_UUID_ENTITLEMENT, STATUS),
    CONSTRAINT fk_novice_root_refund_recovery_review
        FOREIGN KEY (UUID_REVIEW)
        REFERENCES novice_promotion_root_refund_review(UUID_REVIEW),
    CONSTRAINT fk_novice_root_refund_recovery_root
        FOREIGN KEY (ROOT_UUID_ENTITLEMENT)
        REFERENCES novice_promotion_grant(UUID_ENTITLEMENT),
    CONSTRAINT fk_novice_root_refund_recovery_operation
        FOREIGN KEY (UUID_DESTINATION_OPERATION)
        REFERENCES commercial_operation(UUID_OPERATION),
    CONSTRAINT chk_novice_root_refund_recovery_amount CHECK (AMOUNT > 0),
    CONSTRAINT chk_novice_root_refund_recovery_source CHECK (
        SOURCE_KIND IN ('ORIGINAL_APPLICATION','DERIVED_APPLICATION','TRANSFER')
    ),
    CONSTRAINT chk_novice_root_refund_recovery_status CHECK (
        STATUS IN ('PENDING_RECOVERY','RECOVERED','WAIVED','CANCELLED')
    ),
    CONSTRAINT chk_novice_root_refund_recovery_resolution CHECK (
        (STATUS = 'PENDING_RECOVERY'
            AND RESOLVED_AT IS NULL AND RESOLUTION_CODE IS NULL)
        OR (STATUS <> 'PENDING_RECOVERY'
            AND RESOLVED_AT IS NOT NULL AND RESOLUTION_CODE IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000022_add_novice_root_refund_recovery_items.sql','299314a97a3905c63feb9edfcdba9f90392d844c20c88cfe621d5cae81bac3dc');
-- END 2026_09_27_000022_add_novice_root_refund_recovery_items.sql

-- BEGIN 2026_09_27_000023_add_novice_recovery_resolution_evidence.sql sha256=3046955b02a0e356c5e6203359ebbd5f979ce5a4429771e1baa346ec49482d90
-- UC-111 / DEC-23:
-- Resolution of a PENDING_RECOVERY is evidence from an external/accounting
-- workflow. It does NOT create or infer a payment_transaction/factura.
ALTER TABLE novice_promotion_root_refund_recovery
    ADD COLUMN RESOLUTION_ID VARCHAR(100) NULL,
    ADD COLUMN RESOLVED_BY VARCHAR(100) NULL,
    ADD COLUMN RESOLUTION_EVIDENCE_REF VARCHAR(140) NULL,
    ADD UNIQUE KEY uq_novice_recovery_resolution_id (RESOLUTION_ID),
    ADD CONSTRAINT chk_novice_recovery_resolution_evidence CHECK (
        (STATUS = 'PENDING_RECOVERY'
            AND RESOLUTION_ID IS NULL
            AND RESOLVED_BY IS NULL
            AND RESOLUTION_EVIDENCE_REF IS NULL)
        OR (STATUS <> 'PENDING_RECOVERY'
            AND RESOLUTION_ID IS NOT NULL
            AND RESOLVED_BY IS NOT NULL
            AND RESOLUTION_EVIDENCE_REF IS NOT NULL)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000023_add_novice_recovery_resolution_evidence.sql','3046955b02a0e356c5e6203359ebbd5f979ce5a4429771e1baa346ec49482d90');
-- END 2026_09_27_000023_add_novice_recovery_resolution_evidence.sql

-- BEGIN 2026_09_27_000024_add_novice_origin_refund_evidence.sql sha256=7ec9296fe78773b03044d0b42adf57e768044f70768e30eccee505794b683c89
-- UC-111 / DEC-23:
-- Commercial cancellation/recovery items must execute AFTER the actual JASOM
-- refund is confirmed, while the root remains frozen in REFUND_REVIEW.
ALTER TABLE novice_promotion_root_refund_review
    ADD COLUMN ORIGIN_REFUND_EVIDENCE_ID VARCHAR(140) NULL,
    ADD COLUMN ORIGIN_REFUND_CONFIRMED_AT DATETIME NULL,
    ADD COLUMN ORIGIN_REFUNDED_AMOUNT DECIMAL(12,2) NULL,
    ADD UNIQUE KEY uq_novice_origin_refund_evidence (ORIGIN_REFUND_EVIDENCE_ID),
    ADD CONSTRAINT chk_novice_origin_refund_execution_evidence CHECK (
        (STATUS <> 'EXECUTED')
        OR (
            ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
        )
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000024_add_novice_origin_refund_evidence.sql','7ec9296fe78773b03044d0b42adf57e768044f70768e30eccee505794b683c89');
-- END 2026_09_27_000024_add_novice_origin_refund_evidence.sql

-- BEGIN 2026_09_27_000025_add_root_refund_approved_waiting_state.sql sha256=93f17b35929af786ba32f9384b62aa133fd002435044f5cbbed966dad938a637
-- UC-111 / DEC-23:
-- Persist the handoff between FINAL business approval and the external bank
-- refund. The promotion stays frozen in commercial_entitlement.REFUND_REVIEW.
--
-- APPROVED_WAITING_REFUND is NOT execution and contains no bank-refund proof.
ALTER TABLE novice_promotion_root_refund_review
    DROP CHECK chk_novice_root_refund_status,
    DROP CHECK chk_novice_root_refund_decision,
    ADD CONSTRAINT chk_novice_root_refund_status CHECK (
        STATUS IN (
            'PENDING_APPROVAL',
            'APPROVED_WAITING_REFUND',
            'REJECTED',
            'CANCELLED',
            'EXECUTED'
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
        )
    );

CREATE INDEX idx_novice_root_refund_handoff
    ON novice_promotion_root_refund_review (STATUS, DECIDED_AT, REQUESTED_AT);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000025_add_root_refund_approved_waiting_state.sql','93f17b35929af786ba32f9384b62aa133fd002435044f5cbbed966dad938a637');
-- END 2026_09_27_000025_add_root_refund_approved_waiting_state.sql

-- BEGIN 2026_09_27_000025_close_novice_root_refund_recovery_workflow.sql sha256=96348c3c1e75106fc89a6736e6f5f6ae57f3b1310010628f12887a8b9d228b2f
-- UC-111 / DEC-23:
-- Close the recovery WORKFLOW only after every recovery item has a verified
-- final resolution. RECOVERY_RESOLVED does NOT mean every amount was paid:
-- items may be RECOVERED, WAIVED or CANCELLED, each with its own evidence.
--
-- Additive migration: preserve prior migration hashes.
ALTER TABLE novice_promotion_root_refund_review
    DROP CHECK chk_novice_root_refund_status,
    DROP CHECK chk_novice_root_refund_decision,
    ADD COLUMN RECOVERY_COMPLETED_AT DATETIME NULL,
    ADD COLUMN RECOVERY_SUMMARY_JSON JSON NULL,
    ADD CONSTRAINT chk_novice_root_refund_status CHECK (
        STATUS IN (
            'PENDING_APPROVAL','REJECTED','CANCELLED',
            'EXECUTED','RECOVERY_RESOLVED'
        )
    ),
    ADD CONSTRAINT chk_novice_root_refund_decision CHECK (
        (STATUS = 'PENDING_APPROVAL'
            AND DECIDED_BY IS NULL AND DECISION_REASON IS NULL
            AND DECIDED_AT IS NULL AND EXECUTED_AT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL AND RECOVERY_SUMMARY_JSON IS NULL)
        OR (STATUS IN ('REJECTED','CANCELLED')
            AND DECIDED_BY IS NOT NULL AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL AND EXECUTED_AT IS NULL
            AND RECOVERY_COMPLETED_AT IS NULL AND RECOVERY_SUMMARY_JSON IS NULL)
        OR (STATUS = 'EXECUTED'
            AND DECIDED_BY IS NOT NULL AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL AND EXECUTED_AT IS NOT NULL
            AND RECOVERY_COMPLETED_AT IS NULL AND RECOVERY_SUMMARY_JSON IS NULL)
        OR (STATUS = 'RECOVERY_RESOLVED'
            AND DECIDED_BY IS NOT NULL AND DECISION_REASON IS NOT NULL
            AND DECIDED_AT IS NOT NULL AND EXECUTED_AT IS NOT NULL
            AND RECOVERY_COMPLETED_AT IS NOT NULL
            AND RECOVERY_SUMMARY_JSON IS NOT NULL)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000025_close_novice_root_refund_recovery_workflow.sql','96348c3c1e75106fc89a6736e6f5f6ae57f3b1310010628f12887a8b9d228b2f');
-- END 2026_09_27_000025_close_novice_root_refund_recovery_workflow.sql

-- BEGIN 2026_09_27_000026_keep_origin_refund_evidence_after_recovery_closure.sql sha256=e053c78bd563a60a1b95ec7c6e4c8ffe6e900866a6d36d7769eaad5067b2be23
-- UC-111:
-- RECOVERY_RESOLVED is a state AFTER EXECUTED, therefore it must continue
-- requiring the already confirmed original-JASOM refund evidence.
--
-- Additive corrective migration: do not rewrite 000024/000025 hashes.
ALTER TABLE novice_promotion_root_refund_review
    DROP CHECK chk_novice_origin_refund_execution_evidence,
    ADD CONSTRAINT chk_novice_origin_refund_execution_evidence CHECK (
        (STATUS NOT IN ('EXECUTED','RECOVERY_RESOLVED'))
        OR (
            ORIGIN_REFUND_EVIDENCE_ID IS NOT NULL
            AND ORIGIN_REFUND_CONFIRMED_AT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT IS NOT NULL
            AND ORIGIN_REFUNDED_AMOUNT > 0
        )
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_09_27_000026_keep_origin_refund_evidence_after_recovery_closure.sql','e053c78bd563a60a1b95ec7c6e4c8ffe6e900866a6d36d7769eaad5067b2be23');
-- END 2026_09_27_000026_keep_origin_refund_evidence_after_recovery_closure.sql
