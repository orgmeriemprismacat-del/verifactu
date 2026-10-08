-- Add durable cancellation metadata to the generic notification outbox.
-- A pending message may become obsolete before transport (for example when
-- the debt is paid). Cancellation preserves the historical row and prevents
-- a later worker/API claim from sending stale content.

ALTER TABLE notification_outbox
    ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
    ADD COLUMN CANCEL_REASON VARCHAR(120) NULL;
