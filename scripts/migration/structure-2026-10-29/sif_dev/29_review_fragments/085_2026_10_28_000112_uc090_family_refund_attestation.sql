-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_28_000112_uc090_family_refund_attestation.sql
-- Canonical SHA256: ee865d2b80883137a27e40de109d75b64531484ea115ff71b0d76f1acc40da3e
-- Review group: 29_review_fragments

-- Canonical source lines 13-35
CREATE TABLE IF NOT EXISTS uc090_family_refund_attestation (
 EVIDENCE_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 CASE_ID VARCHAR(100) NOT NULL,
 SETTLEMENT_REQUEST_ID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EXTERNAL_REFERENCE VARCHAR(120) NOT NULL,
 ENVIRONMENT VARCHAR(30) NOT NULL,
 KEY_ID VARCHAR(40) NOT NULL,
 STATUS VARCHAR(20) NOT NULL DEFAULT 'CONFIRMED',
 EVIDENCE_JSON LONGTEXT NOT NULL,
 EVIDENCE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 EXTERNAL_SIGNATURE CHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 IMPORTED_BY VARCHAR(100) NOT NULL,
 RECORDED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_uc090_family_refund_case (CASE_ID),
 UNIQUE KEY uq_uc090_family_refund_request (SETTLEMENT_REQUEST_ID),
 UNIQUE KEY uq_uc090_family_refund_external (EXTERNAL_REFERENCE),
 CONSTRAINT fk_uc090_family_attested_case FOREIGN KEY(CASE_ID)
    REFERENCES uc090_family_payer_case(CASE_ID),
 CONSTRAINT chk_uc090_family_refund_status CHECK(STATUS='CONFIRMED'),
 CONSTRAINT chk_uc090_family_refund_env CHECK(ENVIRONMENT='development'),
 CONSTRAINT chk_uc090_family_refund_json CHECK(JSON_VALID(EVIDENCE_JSON)
    AND OCTET_LENGTH(EVIDENCE_JSON)<=8192)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
