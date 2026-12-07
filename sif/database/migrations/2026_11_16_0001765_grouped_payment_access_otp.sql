-- UC-1764: PACK/GRUP OTP extension of the three ALREADY EXISTING SIF tables.
-- Apply manually to sif_dev, once, after inspecting INFORMATION_SCHEMA.
-- No CREATE TABLE, no WEB schema change, no transaction/merchant alteration.
-- MySQL 8.0.16+ enforced CHECK constraints required. PRE/PROD: NOT AUTHORIZED.
-- IMPORTANT: this migration is not idempotent; migration runner must track it.
ALTER TABLE payment_access_contact
    DROP CHECK chk_payment_access_contact_source,
    ADD CONSTRAINT chk_payment_access_contact_source
        CHECK (SOURCE_TYPE IN ('CURS','PACK','GRUP'));

ALTER TABLE payment_access_challenge
    ADD COLUMN SCOPE_SHA256 CHAR(64)
        CHARACTER SET ascii COLLATE ascii_bin NULL AFTER OTP_HASH,
    DROP CHECK chk_payment_challenge_source,
    ADD CONSTRAINT chk_payment_challenge_source
        CHECK (SOURCE_TYPE IN ('CURS','PACK','GRUP')),
    ADD CONSTRAINT chk_payment_challenge_grouped_scope
        CHECK (SOURCE_TYPE='CURS' OR SCOPE_SHA256 IS NOT NULL);

ALTER TABLE payment_access_audit
    DROP CHECK chk_payment_access_audit_source,
    ADD CONSTRAINT chk_payment_access_audit_source
        CHECK (SOURCE_TYPE IN ('CURS','PACK','GRUP'));

-- Before enabling SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED in PAY-DEV:
-- SHOW CREATE TABLE payment_access_contact;
-- SHOW CREATE TABLE payment_access_challenge;
-- SHOW CREATE TABLE payment_access_audit;
-- SELECT SOURCE_TYPE, COUNT(*) FROM payment_access_contact GROUP BY SOURCE_TYPE;
-- No attempt to backfill UNKNOWN group/pack contacts and no bypass via JS.
