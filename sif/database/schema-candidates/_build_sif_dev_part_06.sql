-- SIF_DEV bootstrap part 06 / canonical migrations 51-60. GENERATED.

-- BEGIN 2026_10_04_000035_add_course_change_orchestration.sql sha256=2164c2ad299b71c626b25b23bd069f74bfdafb829cdc2a04246f001d2731a672
-- UC-026 / UC-071. SIF-owned course-change orchestration.
-- The legacy enrollment row is no longer the economic/fiscal source of truth.
-- Phase order is: PREVIEW -> CONFIRMATION -> EVENT -> ECONOMIC -> FISCAL
-- -> ACADEMIC/MOODLE -> COMMUNICATIONS.

CREATE TABLE IF NOT EXISTS course_change_enrollment_lock (
    SOURCE_ENROLLMENT_ID BIGINT NOT NULL PRIMARY KEY,
    UPDATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_change_event (
    UUID_EVENT CHAR(36) NOT NULL PRIMARY KEY,
    IDEMPOTENCY_KEY VARCHAR(160) NOT NULL UNIQUE,
    SOURCE_ENROLLMENT_ID BIGINT NOT NULL,
    TARGET_ENROLLMENT_ID BIGINT NULL,
    PARENT_UUID_EVENT CHAR(36) NULL,
    SOURCE_COURSE VARCHAR(180) NOT NULL,
    TARGET_COURSE VARCHAR(180) NOT NULL,
    PREVIEW_FINGERPRINT CHAR(64) NOT NULL,
    PREVIEW_JSON JSON NOT NULL,
    DECISION_JSON JSON NOT NULL,
    ECONOMIC_ACTION VARCHAR(60) NOT NULL,
    FISCAL_ACTION VARCHAR(60) NOT NULL,
    STATUS VARCHAR(40) NOT NULL,
    ACTOR_ID VARCHAR(100) NOT NULL,
    ACTOR_ROLE VARCHAR(100) NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    REASON VARCHAR(500) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONFIRMED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    ACADEMIC_COMPLETED_AT DATETIME(6) NULL,
    COMPLETED_AT DATETIME(6) NULL,

    KEY idx_course_change_source (SOURCE_ENROLLMENT_ID, CREATED_AT),
    KEY idx_course_change_target (TARGET_ENROLLMENT_ID, CREATED_AT),
    KEY idx_course_change_parent (PARENT_UUID_EVENT),
    KEY idx_course_change_status (STATUS, CREATED_AT),
    KEY idx_course_change_correlation (CORRELATION_ID),

    CONSTRAINT fk_course_change_parent
        FOREIGN KEY (PARENT_UUID_EVENT) REFERENCES course_change_event(UUID_EVENT),

    CONSTRAINT chk_course_change_status CHECK (
        STATUS IN (
            'FISCAL_PENDING',
            'ACADEMIC_PENDING',
            'COMMUNICATION_PENDING',
            'COMPLETED',
            'FAILED_REQUIRES_REVIEW'
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_change_economic_movement (
    UUID_MOVEMENT CHAR(36) NOT NULL PRIMARY KEY,
    UUID_EVENT CHAR(36) NOT NULL,
    IDEMPOTENCY_KEY VARCHAR(180) NOT NULL UNIQUE,
    MOVEMENT_TYPE VARCHAR(50) NOT NULL,
    AMOUNT DECIMAL(12,2) NOT NULL,
    CURRENCY CHAR(3) NOT NULL DEFAULT 'EUR',
    STATUS VARCHAR(30) NOT NULL DEFAULT 'COMMITTED',
    DETAILS_JSON JSON NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    KEY idx_course_change_economic_event (UUID_EVENT, CREATED_AT),
    CONSTRAINT fk_course_change_economic_event
        FOREIGN KEY (UUID_EVENT) REFERENCES course_change_event(UUID_EVENT),
    CONSTRAINT chk_course_change_economic_amount CHECK (AMOUNT >= 0),
    CONSTRAINT chk_course_change_economic_type CHECK (
        MOVEMENT_TYPE IN (
            'REALLOCATE_COLLECTED_FUNDS',
            'RECEIVABLE',
            'APPLY_CREDIT',
            'REFUND_EXCESS',
            'CREATE_CREDIT_EXCESS',
            'NO_MOVEMENT'
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_change_phase_event (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_PHASE_EVENT CHAR(36) NOT NULL UNIQUE,
    UUID_EVENT CHAR(36) NOT NULL,
    PHASE VARCHAR(30) NOT NULL,
    RESULT VARCHAR(30) NOT NULL,
    DETAILS_JSON JSON NULL,
    ACTOR_ID VARCHAR(100) NULL,
    OCCURRED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    KEY idx_course_change_phase (UUID_EVENT, ID),
    CONSTRAINT fk_course_change_phase_event
        FOREIGN KEY (UUID_EVENT) REFERENCES course_change_event(UUID_EVENT),
    CONSTRAINT chk_course_change_phase CHECK (
        PHASE IN (
            'CONFIRMATION',
            'EVENT',
            'ECONOMIC',
            'FISCAL',
            'ACADEMIC',
            'COMMUNICATIONS'
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS course_change_fiscal_effect (
    UUID_EVENT CHAR(36) NOT NULL PRIMARY KEY,
    CLASSIFICATION_EVENT_UUID CHAR(36) NOT NULL,
    UUID_FACTURA_ORIGINAL CHAR(36) NOT NULL,
    UUID_FACTURA_RECTIFICATIVA CHAR(36) NOT NULL,
    UUID_FACTURA_REEMESA CHAR(36) NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'VERIFIED',
    VERIFIED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    KEY idx_course_change_fiscal_original (UUID_FACTURA_ORIGINAL),
    KEY idx_course_change_fiscal_rectification (UUID_FACTURA_RECTIFICATIVA),
    KEY idx_course_change_fiscal_reissued (UUID_FACTURA_REEMESA),

    CONSTRAINT fk_course_change_fiscal_event
        FOREIGN KEY (UUID_EVENT) REFERENCES course_change_event(UUID_EVENT),
    CONSTRAINT fk_course_change_fiscal_original
        FOREIGN KEY (UUID_FACTURA_ORIGINAL) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_course_change_fiscal_rectification
        FOREIGN KEY (UUID_FACTURA_RECTIFICATIVA) REFERENCES factura(UUID_FACTURA),
    CONSTRAINT fk_course_change_fiscal_reissued
        FOREIGN KEY (UUID_FACTURA_REEMESA) REFERENCES factura(UUID_FACTURA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000035_add_course_change_orchestration.sql','2164c2ad299b71c626b25b23bd069f74bfdafb829cdc2a04246f001d2731a672');
-- END 2026_10_04_000035_add_course_change_orchestration.sql

-- BEGIN 2026_10_04_000035_add_enrollment_cancellation_case.sql sha256=ddab5fcff78844c8bede5cac1133740c89b6d82434bcbc6f6b544b545abc2018
-- UC-027 / UC-072. Canonical, idempotent cancellation orchestration.
-- The administrative request is registered here before the economic/fiscal
-- snapshot is resolved. Academic/Moodle effects remain a later explicit phase.
CREATE TABLE IF NOT EXISTS enrollment_cancellation_case (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_CASE CHAR(36) NOT NULL UNIQUE,
    REQUEST_ID VARCHAR(120) NOT NULL UNIQUE,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    ENROLLMENT_ID BIGINT NOT NULL,
    STATE VARCHAR(40) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    ACTOR_ROLES VARCHAR(255) NULL,
    REQUEST_HASH CHAR(64) NOT NULL,
    REQUEST_JSON JSON NOT NULL,
    SNAPSHOT_HASH CHAR(64) NULL,
    SNAPSHOT_JSON JSON NULL,
    DECISION_HASH CHAR(64) NULL,
    DECISION_JSON JSON NULL,
    RESULT_JSON JSON NULL,
    REVIEW_REASON VARCHAR(255) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),
    COMPLETED_AT DATETIME(6) NULL,
    KEY idx_cancellation_case_enrollment (ENROLLMENT_ID, CREATED_AT),
    KEY idx_cancellation_case_state (STATE, CREATED_AT),
    CONSTRAINT chk_cancellation_case_state CHECK (
        STATE IN (
            'ADMIN_REGISTERED',
            'DECISION_REQUIRED',
            'ECONOMIC_FISCAL_APPLIED',
            'ACADEMIC_APPLIED',
            'ACADEMIC_REVIEW_REQUIRED',
            'COMMUNICATION_QUEUED',
            'COMPLETED',
            'REVIEW_REQUIRED'
        )
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000035_add_enrollment_cancellation_case.sql','ddab5fcff78844c8bede5cac1133740c89b6d82434bcbc6f6b544b545abc2018');
-- END 2026_10_04_000035_add_enrollment_cancellation_case.sql

-- BEGIN 2026_10_04_000035_add_tpv_reconciliation_ledger.sql sha256=5545456b30277365d28bdc0da1adbbe245c59ed3b1e266aa717686cb55764bdd
-- UC-025 / TPV reconciliation ledger for /alumnes/pagaments/.
-- Diagnostic only: these tables never create payment_transaction rows.

CREATE TABLE IF NOT EXISTS reconciliation_run (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    UUID_RUN CHAR(36) NOT NULL,
    RECONCILIATION_TYPE VARCHAR(40) NOT NULL,
    SOURCE_SYSTEM VARCHAR(40) NOT NULL,
    INPUT_HASH CHAR(64) NOT NULL,
    IDEMPOTENCY_KEY VARCHAR(191) NOT NULL,
    STATUS VARCHAR(30) NOT NULL,
    STARTED_BY VARCHAR(191) NOT NULL,
    CORRELATION_ID VARCHAR(191) NOT NULL,
    SUMMARY_JSON JSON NULL,
    STARTED_AT DATETIME(6) NOT NULL,
    FINISHED_AT DATETIME(6) NULL,
    PRIMARY KEY (ID),
    UNIQUE KEY UQ_RECONCILIATION_RUN_UUID (UUID_RUN),
    UNIQUE KEY UQ_RECONCILIATION_RUN_IDEMPOTENCY (IDEMPOTENCY_KEY),
    KEY IX_RECONCILIATION_RUN_HASH (INPUT_HASH),
    KEY IX_RECONCILIATION_RUN_STATUS (STATUS, STARTED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reconciliation_item (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    UUID_ITEM CHAR(36) NOT NULL,
    UUID_RUN CHAR(36) NOT NULL,
    ITEM_TYPE VARCHAR(40) NOT NULL,
    SOURCE_REFERENCE VARCHAR(191) NULL,
    UUID_FACTURA CHAR(36) NULL,
    UUID_PAYMENT CHAR(36) NULL,
    RESULT VARCHAR(30) NOT NULL,
    DIFFERENCE_CODE VARCHAR(80) NULL,
    DIFFERENCE_JSON JSON NULL,
    RESOLUTION_STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    RESOLUTION_ACTION VARCHAR(80) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (ID),
    UNIQUE KEY UQ_RECONCILIATION_ITEM_UUID (UUID_ITEM),
    KEY IX_RECONCILIATION_ITEM_RUN (UUID_RUN, ID),
    KEY IX_RECONCILIATION_ITEM_SOURCE (SOURCE_REFERENCE),
    KEY IX_RECONCILIATION_ITEM_PAYMENT (UUID_PAYMENT),
    KEY IX_RECONCILIATION_ITEM_INVOICE (UUID_FACTURA),
    CONSTRAINT FK_RECONCILIATION_ITEM_RUN
        FOREIGN KEY (UUID_RUN) REFERENCES reconciliation_run (UUID_RUN)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000035_add_tpv_reconciliation_ledger.sql','5545456b30277365d28bdc0da1adbbe245c59ed3b1e266aa717686cb55764bdd');
-- END 2026_10_04_000035_add_tpv_reconciliation_ledger.sql

-- BEGIN 2026_10_04_000035_harden_rectification_visibility.sql sha256=d190d78737a82dea4457ca5df35b12dd6d9918ec698d49e7dd8c01f300d38b32
-- A RECTIFICATIVA/RECTIFIES relation is fiscal lineage only.
-- It must never be interpreted as a student-visibility grant.
UPDATE fact_rels
SET VISIBLE_ALUMNE = 0
WHERE SOURCE_TYPE = 'RECTIFICATIVA'
  AND RELATION_TYPE = 'RECTIFIES'
  AND VISIBLE_ALUMNE <> 0;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000035_harden_rectification_visibility.sql','d190d78737a82dea4457ca5df35b12dd6d9918ec698d49e7dd8c01f300d38b32');
-- END 2026_10_04_000035_harden_rectification_visibility.sql

-- BEGIN 2026_10_04_000036_extend_enrollment_fund_non_return.sql sha256=ee32f979cd545f0881a9cfe0f8c4e25b2a70740a8ad06683f74885a56fb85180
-- UC-027 / UC-072.
-- A cancellation decision may explicitly retain already collected funds.
-- NON_RETURN_EXIT consumes those funds from the enrollment ledger without
-- fabricating a REFUND, a credit balance or another bank transaction.

ALTER TABLE enrollment_fund_movement
    DROP CHECK chk_enrollment_fund_type,
    DROP CHECK chk_enrollment_fund_parties,
    ADD CONSTRAINT chk_enrollment_fund_type CHECK (
        MOVEMENT_TYPE IN (
            'EXTERNAL_ALLOCATION',
            'INTERNAL_TRANSFER',
            'REVERSAL',
            'COMPENSATION_ALLOCATION',
            'REFUND_EXIT',
            'CREDIT_CREATE',
            'NON_RETURN_EXIT'
        )
    ),
    ADD CONSTRAINT chk_enrollment_fund_parties CHECK (
        (MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND (
                UUID_CREDIT IS NULL
                OR (
                    UUID_CREDIT IS NOT NULL
                    AND UUID_FACTURA IS NOT NULL
                    AND ID_FACTURA_LINIA IS NOT NULL
                )
            ))
        OR
        (MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND ID_INSC_ORIGEN <> ID_INSC_DESTI
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'REFUND_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'CREDIT_CREATE'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_CREDIT IS NOT NULL)
        OR
        (MOVEMENT_TYPE = 'NON_RETURN_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NULL
            AND UUID_CREDIT IS NULL
            AND UUID_FACTURA IS NULL
            AND ID_FACTURA_LINIA IS NULL)
        OR
        (MOVEMENT_TYPE = 'REVERSAL'
            AND REVERSES_UUID_MOVEMENT IS NOT NULL)
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000036_extend_enrollment_fund_non_return.sql','ee32f979cd545f0881a9cfe0f8c4e25b2a70740a8ad06683f74885a56fb85180');
-- END 2026_10_04_000036_extend_enrollment_fund_non_return.sql

-- BEGIN 2026_10_04_000037_add_cancellation_decision_revision.sql sha256=fd135210d8a7439c470ee0e0153dbb78632acfcf6aa15a0eecd30882465eb049
-- UC-027 / UC-072.
-- Preserve every pending/resolved cancellation decision revision. A case that
-- is REVIEW_REQUIRED may legitimately receive a later, different decision
-- after UC-074/UC-005 or external refund evidence has been completed.
CREATE TABLE IF NOT EXISTS enrollment_cancellation_case_revision (
    ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    UUID_REVISION CHAR(36) NOT NULL UNIQUE,
    REQUEST_ID VARCHAR(120) NOT NULL,
    REVISION_NO INT NOT NULL,
    DECISION_HASH CHAR(64) NOT NULL,
    DECISION_JSON JSON NOT NULL,
    RESULT_JSON JSON NOT NULL,
    REVIEW_REQUIRED TINYINT(1) NOT NULL DEFAULT 0,
    REVIEW_REASON VARCHAR(255) NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_cancellation_revision (REQUEST_ID, REVISION_NO),
    KEY idx_cancellation_revision_request (REQUEST_ID, CREATED_AT),
    CONSTRAINT fk_cancellation_revision_case
        FOREIGN KEY (REQUEST_ID)
        REFERENCES enrollment_cancellation_case(REQUEST_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_04_000037_add_cancellation_decision_revision.sql','fd135210d8a7439c470ee0e0153dbb78632acfcf6aa15a0eecd30882465eb049');
-- END 2026_10_04_000037_add_cancellation_decision_revision.sql

-- BEGIN 2026_10_05_000001_add_payment_bank_name.sql sha256=0a9cff22c0a208e29ca970394df93bea33a61238b0d5322ee8b2184f1ec68568
-- UC-002/UC-023: preserve the operator-visible bank for manual/transfer payments.
--
-- REFERENCIA_BANCARIA remains the external receipt/idempotency evidence.
-- BANK_NAME is descriptive metadata and must not be used as a deduplication key.

ALTER TABLE payment_transaction
    ADD COLUMN BANK_NAME VARCHAR(120) NULL AFTER REFERENCIA_BANCARIA;

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_05_000001_add_payment_bank_name.sql','0a9cff22c0a208e29ca970394df93bea33a61238b0d5322ee8b2184f1ec68568');
-- END 2026_10_05_000001_add_payment_bank_name.sql

-- BEGIN 2026_10_08_000001_add_course_change_economic_pending.sql sha256=728a95b6a37ec1328d01c35a4b8bce8a4becb0b2d8e417a8eb1f8c5eca53b19c
-- UC-006 / UC-071. A confirmed course change may require canonical
-- economic execution after fiscal evidence and before academic/Moodle effects.
ALTER TABLE course_change_event
    DROP CHECK chk_course_change_status;

ALTER TABLE course_change_event
    ADD CONSTRAINT chk_course_change_status CHECK (
        STATUS IN (
            'FISCAL_PENDING',
            'ECONOMIC_PENDING',
            'ACADEMIC_PENDING',
            'COMMUNICATION_PENDING',
            'COMPLETED',
            'FAILED_REQUIRES_REVIEW'
        )
    );

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_08_000001_add_course_change_economic_pending.sql','728a95b6a37ec1328d01c35a4b8bce8a4becb0b2d8e417a8eb1f8c5eca53b19c');
-- END 2026_10_08_000001_add_course_change_economic_pending.sql

-- BEGIN 2026_10_08_000002_add_enrollment_fund_provenance.sql sha256=e97c134f5caec5616b6031a91d6fb940eb1bb23a5816c140c865ee5b66e8208c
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

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_08_000002_add_enrollment_fund_provenance.sql','e97c134f5caec5616b6031a91d6fb940eb1bb23a5816c140c865ee5b66e8208c');
-- END 2026_10_08_000002_add_enrollment_fund_provenance.sql

-- BEGIN 2026_10_08_000003_extend_course_change_fiscal_effect_evidence.sql sha256=6d75e254275579c7382e94f3d5e0b7e2c3f7b2f2af86d8da5af5e863e2fdffcd
-- UC-006 / UC-071. Persist terminal UC-005 execution evidence used to
-- unlock a fiscal-pending course change. Nullable for historical rows.
ALTER TABLE course_change_fiscal_effect
    ADD COLUMN RECTIFICATION_AUDIT_EVENT_UUID CHAR(36) NULL
        AFTER CLASSIFICATION_EVENT_UUID,
    ADD COLUMN RECTIFICATION_OPERATIONAL_EVENT_UUID CHAR(36) NULL
        AFTER RECTIFICATION_AUDIT_EVENT_UUID,
    ADD KEY idx_course_change_fiscal_rect_audit (
        RECTIFICATION_AUDIT_EVENT_UUID
    ),
    ADD KEY idx_course_change_fiscal_rect_operational (
        RECTIFICATION_OPERATIONAL_EVENT_UUID
    ),
    ADD CONSTRAINT fk_course_change_fiscal_rect_audit
        FOREIGN KEY (RECTIFICATION_AUDIT_EVENT_UUID)
        REFERENCES sif_audit_event(UUID_EVENT),
    ADD CONSTRAINT fk_course_change_fiscal_rect_operational
        FOREIGN KEY (RECTIFICATION_OPERATIONAL_EVENT_UUID)
        REFERENCES operational_event(UUID_OPERATIONAL_EVENT);

INSERT INTO sif_schema_migration (MIGRATION_FILE,SHA256) VALUES ('2026_10_08_000003_extend_course_change_fiscal_effect_evidence.sql','6d75e254275579c7382e94f3d5e0b7e2c3f7b2f2af86d8da5af5e863e2fdffcd');
-- END 2026_10_08_000003_extend_course_change_fiscal_effect_evidence.sql
