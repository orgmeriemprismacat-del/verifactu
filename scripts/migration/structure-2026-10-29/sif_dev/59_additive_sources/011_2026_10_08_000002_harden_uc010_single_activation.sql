-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000002_harden_uc010_single_activation.sql
-- Canonical SHA256: da67c60c72140a96da4144ac03d3cf4fe5ab3038a2bd7fc2789304ce368ce249
-- Review group: 59_additive_sources

-- UC-010 · Unicitat física de l'activació per versió.
-- El contracte d'estats només permet DRAFT -> ACTIVE -> SUPERSEDED.
-- Una mateixa UUID_VERSION no es pot activar dues vegades, ni tan sols amb SQL directe.

ALTER TABLE sif_version_activation
    ADD UNIQUE KEY uq_sif_version_activation_once (UUID_VERSION);
