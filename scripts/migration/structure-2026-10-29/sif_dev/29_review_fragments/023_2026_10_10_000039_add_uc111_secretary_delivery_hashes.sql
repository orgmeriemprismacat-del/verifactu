-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql
-- Canonical SHA256: 80fca2a81f50fa8b1c51eac856a00da324509046201e13396f45d565efcda648
-- Review group: 29_review_fragments

-- Canonical source lines 4-6
ALTER TABLE novice_secretary_decision_journal
    ADD COLUMN STUDENT_RECIPIENT_HASH CHAR(64) NULL,
    ADD COLUMN SECRETARY_RECIPIENT_HASH CHAR(64) NULL;
