-- Additive UC116 explicit administrative denial. Apply only through approved deployment.
-- No evidence record or private file is fabricated for a missing document.
-- Existing duplicates must be reconciled explicitly before the unique key can be installed.
ALTER TABLE discount_evidence_work
    DROP FOREIGN KEY fk_uc116_work_evidence,
    MODIFY UUID_EVIDENCE CHAR(36) NULL,
    ADD CONSTRAINT fk_uc116_work_evidence FOREIGN KEY (UUID_EVIDENCE) REFERENCES discount_evidence(UUID_EVIDENCE),
    ADD COLUMN CASE_REVIEW_KEY VARCHAR(80) GENERATED ALWAYS AS
        (CASE WHEN WORK_KIND IN ('REVIEW','PRICE_PROJECTION')
         THEN CONCAT(WORK_KIND,':',UUID_VALIDATION) ELSE NULL END) STORED,
    ADD UNIQUE KEY uq_uc116_case_review (CASE_REVIEW_KEY);
