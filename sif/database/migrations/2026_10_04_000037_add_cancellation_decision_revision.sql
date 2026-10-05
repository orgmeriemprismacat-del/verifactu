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
