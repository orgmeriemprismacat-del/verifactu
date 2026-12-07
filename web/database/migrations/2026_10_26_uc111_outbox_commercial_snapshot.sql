-- PREPARED ONLY. Do not execute without a separate schema/rollout review.
-- Reuse the existing generic outbox; no new JASOM queue or historical backfill.
-- LONGTEXT keeps the exact canonical bytes for SHA2/CAS, unlike JSON storage
-- which may reformat them. NULL historical intents remain unqualified for price.
ALTER TABLE web_sif_integration_outbox
    ADD COLUMN SOURCE_SNAPSHOT_JSON LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    ADD CONSTRAINT chk_web_sif_source_snapshot_json
        CHECK (SOURCE_SNAPSHOT_JSON IS NULL OR JSON_VALID(SOURCE_SNAPSHOT_JSON));
