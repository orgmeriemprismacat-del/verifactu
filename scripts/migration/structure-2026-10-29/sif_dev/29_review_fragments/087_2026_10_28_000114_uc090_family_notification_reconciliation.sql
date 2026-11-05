-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000114_uc090_family_notification_reconciliation.sql
-- Canonical SHA256: 6f4a53debc3b918d5ceffa26b1fb36b376efd0c69a41051e407b39ab52785943
-- Review group: 29_review_fragments

-- Canonical source lines 14-30
CREATE TABLE IF NOT EXISTS uc090_family_notification_reconciliation (
 EVENT_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 CASE_ID VARCHAR(100) NOT NULL,
 REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PROVIDER_REF_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PROVIDER_ACK_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EVIDENCE_REF VARCHAR(200) NOT NULL,
 EVIDENCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EVIDENCE_SIZE INT UNSIGNED NOT NULL,
 REVIEWED_BY VARCHAR(100) NOT NULL,
 RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_uc090_family_smtp_recovery_request (REQUEST_ID),
 CONSTRAINT fk_uc090_family_smtp_outbox FOREIGN KEY(EVENT_KEY)
     REFERENCES uc090_family_notification_outbox(EVENT_KEY),
 CONSTRAINT chk_uc090_family_smtp_evidence CHECK(EVIDENCE_SIZE BETWEEN 1 AND 2097152)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
