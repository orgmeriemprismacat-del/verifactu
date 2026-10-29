-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000003_normalize_uc010_declaration_status.sql
-- Canonical SHA256: b5f49757b5a591b14f20ba5f6b0041a1b4332c60673921509d49e11ff2019b78
-- Review group: 29_review_fragments

-- Canonical source lines 15-18
ALTER TABLE sif_declaration
    MODIFY COLUMN STATUS VARCHAR(30) NOT NULL DEFAULT 'APPROVED',
    ADD CONSTRAINT chk_sif_declaration_status_uc010
        CHECK (STATUS = 'APPROVED');
