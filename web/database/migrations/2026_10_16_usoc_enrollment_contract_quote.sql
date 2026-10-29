-- UC-019 / UC-019a / UC-019b — WEB-owned approved contract price.
-- TECHNICAL CANDIDATE: NOT APPLIED. Requires schema/approval workflow review.
-- A different business operation is needed to approve/import contractual quotes.
-- Never infer these rows from TIPUS_DESC=4 or from affiliate-discount tariff.
-- Amounts stored in euros, exact DECIMAL(12,2); times stored in UTC.
-- No invoice, fiscal, Redsys or SIF write in this migration.

CREATE TABLE IF NOT EXISTS usoc_enrollment_contract_quote (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ID_INSC BIGINT NOT NULL,
    IDPAG BIGINT NOT NULL,
    ID_PREU BIGINT NOT NULL,
    COURSE_YEAR SMALLINT UNSIGNED NOT NULL,
    COURSE_MONTH VARCHAR(20) NOT NULL,
    COURSE_CODE VARCHAR(80) NOT NULL,
    CONTRACT_REF VARCHAR(180) NOT NULL,
    APPROVAL_REF VARCHAR(180) NOT NULL,
    APPROVED_BY VARCHAR(120) NOT NULL,
    APPROVED_AT DATETIME(6) NOT NULL,
    VALID_UNTIL DATETIME(6) NULL,
    BASE_AMOUNT DECIMAL(12,2) NOT NULL,
    DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
    CONTRACT_AMOUNT DECIMAL(12,2) NOT NULL,
    STUDENT_AMOUNT DECIMAL(12,2) NOT NULL,
    ENTITY_AMOUNT DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_usoc_quote_inscription (ID_INSC),
    KEY idx_usoc_quote_idpag_price (IDPAG, ID_PREU),
    CONSTRAINT chk_usoc_quote_ids CHECK (ID_INSC > 0 AND IDPAG > 0 AND ID_PREU > 0),
    CONSTRAINT chk_usoc_quote_amounts CHECK (
        BASE_AMOUNT > 0 AND DISCOUNT_AMOUNT > 0
        AND BASE_AMOUNT > DISCOUNT_AMOUNT
        AND CONTRACT_AMOUNT = BASE_AMOUNT - DISCOUNT_AMOUNT
        AND STUDENT_AMOUNT = 10.00
        AND ENTITY_AMOUNT > 0
        AND CONTRACT_AMOUNT = STUDENT_AMOUNT + ENTITY_AMOUNT
    ),
    CONSTRAINT chk_usoc_quote_validity CHECK (
        VALID_UNTIL IS NULL OR VALID_UNTIL > APPROVED_AT
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only revocation; do not UPDATE approved amounts in place.
CREATE TABLE IF NOT EXISTS usoc_enrollment_quote_revocation (
    QUOTE_ID BIGINT UNSIGNED NOT NULL,
    REVOCATION_REF VARCHAR(180) NOT NULL,
    REVOKED_BY VARCHAR(120) NOT NULL,
    REVOKED_AT DATETIME(6) NOT NULL,
    PRIMARY KEY (QUOTE_ID),
    CONSTRAINT fk_usoc_quote_revocation FOREIGN KEY (QUOTE_ID)
        REFERENCES usoc_enrollment_contract_quote (ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Deployment gate, not performed: approve a separate authorized admin writer
-- and DB grants (PAY reader SELECT only; WEB approver INSERT; never UPDATE
-- approved amounts). Historical inscripcions remain without quotes until
-- each agreement/edition/discount is independently corroborated.
