-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000016_group_school_administrative_evidence.sql
-- Canonical SHA256: e4d6adc36463e959ff609aacd3e51fcb29aba8877d0c93be2feff49730efb25c
-- Review group: 29_review_fragments

-- Canonical source lines 3-4
ALTER TABLE group_school_payer_assumption
    ADD COLUMN ADMINISTRATIVE_DECISION_JSON JSON NULL;
