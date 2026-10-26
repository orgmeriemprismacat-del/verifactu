-- REVIEW CANDIDATE ONLY. Do not apply to hosting as a migration.
-- SIF-owned fiscal consent; no payment, invoice or legacy enrollment writes.
-- INSERT/SELECT-only runtime grants and retention must be reviewed separately.
-- No cross-server FK: the commercial source is revalidated on every use.
CREATE TABLE uc130_billing_consent (
    consent_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    consent_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor VARCHAR(120) NOT NULL,
    terminal VARCHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    company_reference VARCHAR(128) NOT NULL,
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    commercial_version BIGINT UNSIGNED NOT NULL,
    enrollment_ids JSON NOT NULL,
    scope_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    scope_json JSON NOT NULL,
    request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    confirmation_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fiscal_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    confirmation_json JSON NOT NULL,
    confirmed_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (consent_id),
    UNIQUE KEY uc130_consent_uuid (consent_uuid),
    UNIQUE KEY uc130_consent_request (actor, request_id),
    KEY uc130_consent_current (group_id, commercial_version, consent_id),
    CHECK (commercial_version > 0),
    CHECK (JSON_TYPE(enrollment_ids) = 'ARRAY' AND JSON_LENGTH(enrollment_ids) BETWEEN 1 AND 200),
    CHECK (JSON_TYPE(scope_json) = 'OBJECT' AND JSON_TYPE(confirmation_json) = 'OBJECT'),
    CHECK (expires_at = DATE_ADD(confirmed_at, INTERVAL 1800 SECOND))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Explicit new consent creates a new row; replay never renews the timestamp.
DELIMITER //
CREATE TRIGGER uc130_billing_consent_no_update BEFORE UPDATE ON uc130_billing_consent
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130 billing consent is immutable'; END//
CREATE TRIGGER uc130_billing_consent_no_delete BEFORE DELETE ON uc130_billing_consent
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC130 billing consent is immutable'; END//
DELIMITER ;
