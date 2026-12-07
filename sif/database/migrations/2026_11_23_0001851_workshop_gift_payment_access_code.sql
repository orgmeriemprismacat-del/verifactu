-- UC-1764 extension: TALLER/REGAL payment access code, exclusively sif_dev.
-- Requires 2026_11_14_0001764 and 2026_11_16_0001765 first.
-- Not idempotent; inspect INFORMATION_SCHEMA + migration history before use.
-- PRE/PROD explicitly not authorized. No invoice, payment or fiscal schema change.

ALTER TABLE payment_access_contact
    DROP CHECK chk_payment_access_contact_source,
    ADD CONSTRAINT chk_payment_access_contact_source
        CHECK (SOURCE_TYPE IN ('CURS','PACK','GRUP','TALLER','REGAL'));

ALTER TABLE payment_access_challenge
    DROP CHECK chk_payment_challenge_source,
    ADD CONSTRAINT chk_payment_challenge_source
        CHECK (SOURCE_TYPE IN ('CURS','PACK','GRUP','TALLER','REGAL')),
    DROP CHECK chk_payment_challenge_grouped_scope,
    ADD CONSTRAINT chk_payment_challenge_grouped_scope
        CHECK (SOURCE_TYPE IN ('CURS','TALLER','REGAL')
               OR SCOPE_SHA256 IS NOT NULL);

ALTER TABLE payment_access_audit
    DROP CHECK chk_payment_access_audit_source,
    ADD CONSTRAINT chk_payment_access_audit_source
        CHECK (SOURCE_TYPE IN ('CURS','PACK','GRUP','TALLER','REGAL'));

-- Before enabling TALLER/REGAL:
-- SHOW CREATE TABLE payment_access_contact;
-- SHOW CREATE TABLE payment_access_challenge;
-- SHOW CREATE TABLE payment_access_audit;
-- Verify all other SIF authorization and SMTP prerequisites by source.
