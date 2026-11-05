-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_04_000001_harden_uc010_version_governance.sql
-- Canonical SHA256: 600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92
-- Review group: 29_review_fragments

-- Canonical source lines 9-16
ALTER TABLE sif_version
    ADD COLUMN ACTIVE_UNIQUE_GUARD TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN STATUS = 'ACTIVE' THEN 1 ELSE NULL END
        ) STORED,
    ADD UNIQUE KEY uq_sif_version_single_active (ACTIVE_UNIQUE_GUARD),
    ADD CONSTRAINT chk_sif_version_status_uc010
        CHECK (STATUS IN ('DRAFT', 'ACTIVE', 'SUPERSEDED'));

-- Canonical source lines 18-20
ALTER TABLE sif_version_activation
    ADD CONSTRAINT chk_sif_version_activation_status_uc010
        CHECK (STATUS = 'ACTIVATED');
