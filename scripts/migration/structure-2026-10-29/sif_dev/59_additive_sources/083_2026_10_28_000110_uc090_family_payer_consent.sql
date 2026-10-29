-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000110_uc090_family_payer_consent.sql
-- Canonical SHA256: 3d4821fc353efa96df8960b9e94fda9fceee8962da7cddf026919a9070f236e9
-- Review group: 59_additive_sources

-- UC090: one authenticated choice per legitimate original payer in a family.
-- PREPARED ONLY: never execute against a DB until release validation.
-- No choice in this schema creates credit, refund, or financial authority.
CREATE TABLE IF NOT EXISTS uc090_family_payer_case (
 CASE_ID VARCHAR(100) NOT NULL PRIMARY KEY,
 REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 APPROVAL_ID VARCHAR(100) NOT NULL,
 ID_INSC INT UNSIGNED NOT NULL,
 PAYER_PARTY_KEY VARCHAR(100) NOT NULL,
 IDENTITY_BINDING_ID VARCHAR(120) NOT NULL,
 SOURCE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PARENT_ALLOCATION_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PAYER_SLICE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 AMOUNT_CENTS BIGINT UNSIGNED NOT NULL,
 SNAPSHOT_JSON LONGTEXT NOT NULL,
 SNAPSHOT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EXPIRES_AT DATETIME(6) NOT NULL,
 STATUS VARCHAR(45) NOT NULL DEFAULT 'AWAITING_CHOICE',
 CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_uc090_family_payer_case_owner (REQUEST_ID, PAYER_PARTY_KEY),
 CONSTRAINT fk_uc090_family_payer_parent FOREIGN KEY (REQUEST_ID)
   REFERENCES uc090_family_payer_allocation(REQUEST_ID),
 CONSTRAINT fk_uc090_family_payer_identity FOREIGN KEY (IDENTITY_BINDING_ID)
   REFERENCES fiscal_document_identity_binding(IDENTITY_BINDING_ID),
 CONSTRAINT chk_uc090_family_payer_amount CHECK(AMOUNT_CENTS BETWEEN 1 AND 99999999999),
 CONSTRAINT chk_uc090_family_payer_status CHECK(STATUS IN ('AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT')),
 CONSTRAINT chk_uc090_family_payer_snapshot CHECK(JSON_VALID(SNAPSHOT_JSON) AND OCTET_LENGTH(SNAPSHOT_JSON)<=65536)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uc090_family_payer_consent (
 CASE_ID VARCHAR(100) NOT NULL PRIMARY KEY,
 REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 ACTOR_ID VARCHAR(100) NOT NULL,
 IDENTITY_BINDING_ID VARCHAR(120) NOT NULL,
 CHOICE_OPTION VARCHAR(30) NOT NULL,
 SOURCE_FINGERPRINT CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 AMOUNT_CENTS BIGINT UNSIGNED NOT NULL,
 EVIDENCE_JSON LONGTEXT NOT NULL,
 EVIDENCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_uc090_family_choice_request (REQUEST_ID),
 CONSTRAINT fk_uc090_family_choice_case FOREIGN KEY (CASE_ID)
   REFERENCES uc090_family_payer_case(CASE_ID),
 CONSTRAINT chk_uc090_family_choice_option CHECK(CHOICE_OPTION IN ('REFUND','CREDIT_BALANCE')),
 CONSTRAINT chk_uc090_family_choice_amount CHECK(AMOUNT_CENTS BETWEEN 1 AND 99999999999),
 CONSTRAINT chk_uc090_family_choice_bytes CHECK(JSON_VALID(EVIDENCE_JSON) AND OCTET_LENGTH(EVIDENCE_JSON)<=16384)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Grants: case-specific UC090_AUTHORIZE_PAYER staff role before "open".
-- CAMPUS must be HMAC authenticated and independently identity-bound before choose.
-- No INSERT/UPDATE/DELETE on case or consent for generic payment users.
