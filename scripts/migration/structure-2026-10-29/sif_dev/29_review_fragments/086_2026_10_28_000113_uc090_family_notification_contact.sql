-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000113_uc090_family_notification_contact.sql
-- Canonical SHA256: 827c96d10c3ddca98346ed0ee3525eeb7879a1470b74301b1630d6618c4e71ff
-- Review group: 29_review_fragments

-- Canonical source lines 14-34
CREATE TABLE IF NOT EXISTS uc090_family_notification_contact (
 CASE_ID VARCHAR(100) NOT NULL PRIMARY KEY,
 IDENTITY_BINDING_ID VARCHAR(120) NOT NULL,
 IDENTITY_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PAYER_PARTY_KEY VARCHAR(100) NOT NULL,
 VERIFIED_EMAIL VARCHAR(254) NOT NULL,
 RECIPIENT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EVIDENCE_REF VARCHAR(200) NOT NULL,
 EVIDENCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EVIDENCE_SIZE INT UNSIGNED NOT NULL,
 REVIEW_STATEMENT VARCHAR(2000) NOT NULL,
 REVIEWED_BY VARCHAR(100) NOT NULL,
 STATUS VARCHAR(16) NOT NULL DEFAULT 'ACTIVE',
 AUTHORIZED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CONSTRAINT fk_uc090_family_contact_case FOREIGN KEY(CASE_ID)
    REFERENCES uc090_family_payer_case(CASE_ID),
 CONSTRAINT fk_uc090_family_contact_identity FOREIGN KEY(IDENTITY_BINDING_ID)
    REFERENCES fiscal_document_identity_binding(IDENTITY_BINDING_ID),
 CONSTRAINT chk_uc090_family_contact_proof CHECK(EVIDENCE_SIZE BETWEEN 1 AND 2097152),
 CONSTRAINT chk_uc090_family_contact_status CHECK(STATUS='ACTIVE')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Canonical source lines 35-38
ALTER TABLE uc090_family_notification_outbox
 ADD COLUMN RECIPIENT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD COLUMN AUTHORIZATION_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD COLUMN CLAIMED_AT DATETIME(6) NULL;
