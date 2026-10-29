-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_04_000033_serialize_usoc_validation_by_inscription.sql
-- Canonical SHA256: f0fe7e85a596e111d64f1a68ab835b0390027c2f9fd95e9e5eee7d8c938358aa
-- Review group: 59_additive_sources

ALTER TABLE usoc_validation_decision
    ADD COLUMN ACTIVE_ID_INSC BIGINT
        GENERATED ALWAYS AS (
            CASE WHEN STATE = 'REQUESTED' THEN ID_INSC ELSE NULL END
        ) STORED,
    ADD UNIQUE KEY uq_usoc_validation_active_inscription (ACTIVE_ID_INSC);
