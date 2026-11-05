-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql
-- Canonical SHA256: 704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a
-- Review group: 29_review_fragments

-- Canonical source lines 20-22
ALTER TABLE sif_version_state
    ADD CONSTRAINT chk_sif_version_state_singleton_uc010
        CHECK (ID = 1);
