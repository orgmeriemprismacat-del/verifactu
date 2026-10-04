ALTER TABLE document_job
    ADD COLUMN CLAIM_TOKEN CHAR(36) NULL AFTER LOCKED_AT,
    ADD KEY idx_document_job_claim (STATUS, CLAIM_TOKEN),
    ADD KEY idx_document_job_stale (STATUS, LOCKED_AT);
