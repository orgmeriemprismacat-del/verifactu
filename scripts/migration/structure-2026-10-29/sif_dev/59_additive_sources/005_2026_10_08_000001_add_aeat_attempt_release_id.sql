-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000001_add_aeat_attempt_release_id.sql
-- Canonical SHA256: d90ede3d48f167cf498c61ae54e479f9c3bc77980a90fb173619b42719038bd9
-- Review group: 59_additive_sources

ALTER TABLE aeat_submission_attempt
    ADD COLUMN RELEASE_ID VARCHAR(128) NULL AFTER ENDPOINT_CODE,
    ADD KEY idx_aeat_attempt_release (ENVIRONMENT, RELEASE_ID);
