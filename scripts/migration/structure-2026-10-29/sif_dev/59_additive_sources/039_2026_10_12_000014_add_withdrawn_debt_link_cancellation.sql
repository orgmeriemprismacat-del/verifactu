-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql
-- Canonical SHA256: 8282dc48660d9a0dd30ccc10b83b573fccb839044c8cd32103b0edb48b95c71a
-- Review group: 59_additive_sources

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
