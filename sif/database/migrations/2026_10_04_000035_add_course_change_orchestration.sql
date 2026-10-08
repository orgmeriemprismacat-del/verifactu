-- UC-026 / UC-071. SIF-owned course-change orchestration.
-- The legacy enrollment row is no longer the economic/fiscal source of truth.
-- Phase order is: PREVIEW -> CONFIRMATION -> EVENT -> FISCAL_IF_REQUIRED
-- -> ECONOMIC_EXECUTION -> ACADEMIC/MOODLE -> COMMUNICATIONS.

CREATE TABLE IF NOT EXISTS course_change_enrollment_lock (
    SOURCE_ENROLLMENT_ID BIGINT NOT NULL PRIMARY KEY,
    UPDATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IMPORTANT: 2026_09_15_000003_add_functional_audit_control.sql already
-- created a different table named course_change_event (UUID_CHANGE model).
-- Preserve that historical audit table under an explicit legacy name before
-- creating the UC-026/071 orchestration aggregate expected by the code below.
RENAME TABLE course_change_event
    TO course_change_event_legacy_20260915;

CREATE TABLE course_change_event (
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
