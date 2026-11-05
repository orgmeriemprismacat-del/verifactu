-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000001_guard_active_usoc_course_change.sql
-- Canonical SHA256: 90a34d9fe5deef281ec0b2476b53e171eb07bc00035493520a46e9e407e8ae86
-- Review group: 59_additive_sources

ALTER TABLE usoc_lifecycle_execution
    ADD COLUMN ACTIVE_COURSE_CHANGE_KEY VARCHAR(100)
        GENERATED ALWAYS AS (
            CASE
                WHEN OPERATION = 'COURSE_CHANGE'
                 AND STATE IN ('REQUESTED', 'REVIEW_REQUIRED')
                THEN CONCAT(ID_INSC, ':', IDPAG)
                ELSE NULL
            END
        ) STORED,
    ADD UNIQUE KEY uq_usoc_lifecycle_active_course_change (ACTIVE_COURSE_CHANGE_KEY);
