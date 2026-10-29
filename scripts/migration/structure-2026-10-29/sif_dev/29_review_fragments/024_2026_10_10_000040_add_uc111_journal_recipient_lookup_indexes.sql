-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql
-- Canonical SHA256: 8a67c5d96128caeeb064ae46ccc9d4dfac3bcf32b947246ac75422f6d55bb601
-- Review group: 29_review_fragments

-- Canonical source lines 4-6
ALTER TABLE novice_secretary_decision_journal
    ADD INDEX idx_uc111_journal_student_notice (STUDENT_UUID_NOTIFICATION),
    ADD INDEX idx_uc111_journal_secretary_notice (SECRETARY_UUID_NOTIFICATION);
