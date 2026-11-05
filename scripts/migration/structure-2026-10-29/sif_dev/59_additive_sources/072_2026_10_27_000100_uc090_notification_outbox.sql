-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000100_uc090_notification_outbox.sql
-- Canonical SHA256: 56af960b319fac1fd7ab0b178e9574d92cf5c216c7ca90e1c3d761a0da23a6b2
-- Review group: 59_additive_sources

-- UC-090 additive, NOT DEPLOYED. Requires the 000090 and 000092 UC090 tables.
-- Delivery intent only: no address, banking information or private document bytes.
-- Do not dispatch until authenticated recipient/representation and approved channel
-- are obtained independently; no financial effect can originate here.
CREATE TABLE IF NOT EXISTS uc090_notification_outbox (
    EVENT_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    CASE_ID VARCHAR(100) NOT NULL,
    EVENT_TYPE VARCHAR(30) NOT NULL,
    EVIDENCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATUS VARCHAR(24) NOT NULL DEFAULT 'PENDING',
    ATTEMPTS INT UNSIGNED NOT NULL DEFAULT 0,
    NEXT_ATTEMPT_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    LEASE_TOKEN CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    LEASE_UNTIL DATETIME(6) NULL,
    LAST_CODE VARCHAR(80) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_uc090_notification_case_type (CASE_ID, EVENT_TYPE),
    KEY idx_uc090_notification_delivery (STATUS, NEXT_ATTEMPT_AT, LEASE_UNTIL),
    CONSTRAINT fk_uc090_notification_choice FOREIGN KEY (CASE_ID)
        REFERENCES uc090_late_discount_choice(CASE_ID),
    CONSTRAINT chk_uc090_notification_type CHECK
        (EVENT_TYPE IN ('CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED')),
    CONSTRAINT chk_uc090_notification_status CHECK
        (STATUS IN ('PENDING','SENDING','SENT','REVIEW_REQUIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
