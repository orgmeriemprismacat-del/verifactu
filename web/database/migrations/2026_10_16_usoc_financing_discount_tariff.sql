-- DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. No prices or agreements are seeded.
-- Apply after 2026_10_16_usoc_enrollment_contract_quote.sql, before the WEB writer.
-- TIPUS=0 keeps the private financing tariff out of the legacy public selector
-- (TIPUS!=0); affiliation continues using TIPUS=4, unchanged.
ALTER TABLE descomptes
    ADD COLUMN USOC_PAYMENT_MODEL VARCHAR(32) NULL,
    ADD COLUMN USOC_COURSE_YEAR SMALLINT UNSIGNED NULL,
    ADD COLUMN USOC_CONTRACT_REF VARCHAR(180) NULL,
    ADD COLUMN USOC_APPROVAL_REF VARCHAR(180) NULL,
    ADD COLUMN USOC_APPROVED_BY VARCHAR(120) NULL,
    ADD INDEX idx_usoc_financing_tariff (ID_PREU, TIPUS, USOC_PAYMENT_MODEL, USOC_COURSE_YEAR);

-- descomptes.PREU is the final contractual price, NOT the discount amount.
-- MODEL=ENTITY_FINANCING, TIPUS=0, exact CURS/MES/year, no TOTS or hours fallback.
-- Existing records stay NULL and are never reclassified automatically.
-- inscripcions and usoc_enrollment_contract_quote must both be InnoDB for
-- enrollment + frozen quote atomicity. Runtime preflight refuses MyISAM.
-- Do not convert historical tables automatically with this migration.
