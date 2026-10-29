-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000002_add_notification_cancellation.sql
-- Canonical SHA256: dbd6ddbd1dd010b155e59783a2eef1197ce8912366814d16c16cf5738eb7225b
-- Review group: 59_additive_sources

-- Add durable cancellation metadata to the generic notification outbox.
-- A pending message may become obsolete before transport (for example when
-- the debt is paid). Cancellation preserves the historical row and prevents
-- a later worker/API claim from sending stale content.

ALTER TABLE notification_outbox
    ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
    ADD COLUMN CANCEL_REASON VARCHAR(120) NULL;
