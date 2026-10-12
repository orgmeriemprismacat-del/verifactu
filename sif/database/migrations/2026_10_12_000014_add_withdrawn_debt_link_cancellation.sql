-- Audited cancellation of a NEW withdrawal debt bearer link.
-- Does not modify the original enrollment, F1, funds or settled receipts.
CREATE TABLE IF NOT EXISTS withdrawn_course_debt_link_cancellation (
    UUID_AUTH CHAR(36) NOT NULL PRIMARY KEY,
    ACTOR_ID VARCHAR(120) NOT NULL,
    REASON_CODE VARCHAR(40) NOT NULL,
    CANCELLED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_withdrawn_debt_link_cancellation_auth
      FOREIGN KEY (UUID_AUTH)
      REFERENCES withdrawn_course_debt_authorization(UUID_AUTH),
    CONSTRAINT chk_withdrawn_debt_link_cancellation_reason
      CHECK (REASON_CODE IN ('ADMIN_INVALIDATION'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
