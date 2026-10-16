-- DEC-UC112-RENEWAL-2026-10-16-01. Prepare only; never apply automatically.
-- Durable authorization to retire an expired unpaid CURS/USOC/GRUP/PACK attempt.
-- No synthetic Redsys notification, payment, invoice or enrollment is created.
CREATE TABLE IF NOT EXISTS redsys_verified_intent_retirement (
    UUID_INTENT CHAR(36) NOT NULL PRIMARY KEY,
    DS_ORDER VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UUID_OPERATION CHAR(36) NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    SOURCE_TYPE VARCHAR(32) NOT NULL,
    SOURCE_ID VARCHAR(180) NOT NULL,
    SNAPSHOT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    BANK_REFERENCE VARCHAR(180) NOT NULL,
    BANK_EVIDENCE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    BANK_VERIFIED_AT DATETIME NOT NULL,
    VERIFIED_BY VARCHAR(120) NOT NULL,
    CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_verified_retirement_order (DS_ORDER),
    KEY idx_verified_retirement_operation (UUID_OPERATION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Application writes INSERT only. Preserve the bank evidence privately by its
-- digest/reference; never put bank credentials, full receipts or PII in CLI output.
